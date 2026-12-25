import os
from collections import OrderedDict
from hashlib import sha256
from threading import Lock
from time import monotonic
import hmac
import json

from flask import Flask, request, jsonify
import requests
from config import OLLAMA_URL, EMBED_MODEL
from retrieve import collection
from rag import analyze_essay, retrieve_essay_context

app = Flask(__name__)

app.config["MAX_CONTENT_LENGTH"] = 1024 * 1024

API_KEY = os.environ["RAG_API_KEY"]
if not API_KEY:
    raise RuntimeError("RAG_API_KEY must be set to a nonempty value.")

LANGUAGETOOL_URL = os.getenv("LANGUAGETOOL_BASE_URL", "http://127.0.0.1:8081")


def authorized():
    return hmac.compare_digest(request.headers.get("X-API-Key", ""), API_KEY)


def upstream_json(url, timeout, **payload):
    try:
        response = requests.post(url, timeout=(5, timeout), **payload)
        if not response.ok:
            return {}, response.status_code
        result = response.json()
        if isinstance(result, dict):
            return result, response.status_code
    except (requests.RequestException, ValueError):
        app.logger.warning("An assessment dependency could not return JSON.")
    return {}, 502


# Keep only document excerpts under a digest for repeated questions on one draft.
_guidance_cache = OrderedDict()
_cache_lock = Lock()


def review_guidance(essay):
    cache_enabled = os.getenv("RAG_DISABLE_GUIDANCE_CACHE") != "1"
    key = sha256(essay.encode()).digest()
    with _cache_lock:
        cached = _guidance_cache.get(key) if cache_enabled else None
        if cached and monotonic() - cached[0] < 300:
            _guidance_cache.move_to_end(key)
            return cached[1], True
    passages = [
        {"source": os.path.basename(doc["source"]), "chunk": doc.get("chunk"),
         "distance": float(doc["distance"]), "text": doc["text"].strip()[:450]}
        for doc in retrieve_essay_context(essay)[:8] if doc["text"].strip() and doc["distance"] < 1.0
    ]
    if passages and cache_enabled:
        with _cache_lock:
            _guidance_cache[key] = (monotonic(), passages)
            if len(_guidance_cache) > 32:
                _guidance_cache.popitem(last=False)
    return passages, False


def guidance_passages(essay):
    return [
        document["text"].strip()[:450]
        for document in retrieve_essay_context(essay)[:8]
        if document["text"].strip()
    ]


@app.post("/api/grammar")
def grammar():
    if not authorized():
        return jsonify(error="unauthorized"), 401

    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        return jsonify(error="invalid_request"), 400

    essay, language, timeout = (data.get(field) for field in ("text", "language", "timeout"))
    if (not isinstance(essay, str) or not 1 <= len(essay) <= 15000
            or not isinstance(language, str) or not language
            or type(timeout) is not int or timeout < 1):
        return jsonify(error="invalid_request"), 400

    result, status = upstream_json(
        LANGUAGETOOL_URL.rstrip("/") + "/v2/check",
        timeout,
        data={"text": essay, "language": language},
    )
    if not 200 <= status < 300:
        return jsonify(error="grammar_unavailable", upstream_status=status), 502
    return jsonify(result)


@app.post("/api/assess")
def assess():
    if not authorized():
        return jsonify(error="unauthorized"), 401

    data = request.get_json(silent=True)
    if not isinstance(data, dict):
        return jsonify(error="invalid_request"), 400

    model, schema, options, messages, timeout = (
        data.get(field) for field in ("model", "format", "options", "messages", "timeout")
    )
    if (not isinstance(model, str) or not model or not isinstance(schema, dict)
            or not isinstance(options, dict) or not isinstance(messages, list) or len(messages) != 2
            or type(timeout) is not int or timeout < 1):
        return jsonify(error="invalid_request"), 400

    if any(not isinstance(message, dict) or message.get("role") != role
           or not isinstance(message.get("content"), str)
           for message, role in zip(messages, ("system", "user"))):
        return jsonify(error="invalid_request"), 400

    system, user = messages
    try:
        submission = json.loads(user["content"])
    except ValueError:
        return jsonify(error="invalid_request"), 400
    essay = submission.get("essay") if isinstance(submission, dict) else None
    if not isinstance(essay, str) or not essay.strip() or len(essay) > 15000:
        return jsonify(error="invalid_request"), 400

    # The offline FYP evaluation command can run a matched baseline.
    use_guidance = data.get("evaluation_without_guidance") is not True
    submission.pop("writing_guidance", None)
    passages, cache_hit = [], False
    if use_guidance:
        try:
            passages, cache_hit = review_guidance(essay.strip())
            guidance = [item["text"] for item in passages]
        except Exception:
            app.logger.exception("Writing guidance retrieval failed.")
            return jsonify(error="guidance_unavailable"), 503
        if not guidance:
            return jsonify(error="guidance_unavailable"), 503

        submission["writing_guidance"] = guidance
    result, status = upstream_json(
        OLLAMA_URL.rstrip("/") + "/api/chat",
        timeout,
        json={
            "model": model,
            "stream": False,
            "keep_alive": "10m",
            "format": schema,
            "options": options,
            "messages": [system, {"role": "user", "content": json.dumps(submission, ensure_ascii=False)}],
        },
    )
    if status == 404:
        return jsonify(error="model_unavailable"), 502
    if not 200 <= status < 300:
        return jsonify(error="ollama_unavailable", upstream_status=status), 502

    return jsonify({**result, "rag_used": use_guidance, "guidance_cache_hit": cache_hit,
                    "references": [{"source": item["source"], "chunk": item["chunk"],
                                    "distance": item["distance"], "excerpt": item["text"][:180]} for item in passages]})



@app.get("/api/status")
def service_status():
    if not authorized():
        return jsonify(error="unauthorized"), 401

    status = {"flask": "online", "ollama": "offline", "language_tool": "offline",
              "chroma": "offline", "models": [], "embedding": EMBED_MODEL, "passages": None}
    try:
        response = requests.get(OLLAMA_URL.rstrip("/") + "/api/tags", timeout=(1, 2))
        response.raise_for_status()
        entries = response.json()["models"]
        status["models"] = [item["name"] for item in entries]
        status["ollama"] = "online"
    except (requests.RequestException, KeyError, TypeError, ValueError):
        pass
    try:
        response = requests.get(LANGUAGETOOL_URL.rstrip("/") + "/v2/languages", timeout=(1, 2))
        response.raise_for_status()
        languages = response.json()
        if isinstance(languages, list) and languages:
            status["language_tool"] = "online"
    except (requests.RequestException, ValueError):
        pass
    try:
        status["passages"] = collection.count()
        status["chroma"] = "online" if status["passages"] else "empty"
    except Exception:
        app.logger.warning("Could not read the retrieval index.")
    return jsonify(status)


# Health check endpoint
@app.route("/api/health", methods=["GET"])
def health():

    return jsonify({
        "status": "ok",
        "service": "Essay RAG API"
    }), 200


# Essay analysis endpoint
@app.route("/api/analyze", methods=["POST"])
def analyze():

    provided_key = request.headers.get("X-API-Key", "")

    if not hmac.compare_digest(provided_key, API_KEY):
        return jsonify({
            "success": False,
            "message": "Unauthorized"
        }), 401

    try:

        data = request.get_json(silent=True)

        if not isinstance(data, dict):
            return jsonify({
                "success": False,
                "message": "Invalid JSON request"
            }), 400

        essay = data.get("essay", "")

        if not isinstance(essay, str):
            return jsonify({
                "success": False,
                "message": "Essay must be text"
            }), 400

        essay = essay.strip()

        if not essay:
            return jsonify({
                "success": False,
                "message": "Essay is required"
            }), 400

        if len(essay.split()) < 20:
            return jsonify({
                "success": False,
                "message": "Essay must contain at least 20 words"
            }), 400

        if len(essay) > 10000:
            return jsonify({
                "success": False,
                "message": "Essay exceeds maximum length"
            }), 400

        # Execute existing RAG pipeline
        result = analyze_essay(essay)

        return jsonify({
            "success": True,
            "message": "Essay analyzed successfully",
            "data": result
        }), 200

    except Exception:

        app.logger.exception("Essay analysis failed")

        return jsonify({
            "success": False,
            "message": "Essay analysis failed"
        }), 500

@app.post("/api/retrieve")
def retrieve():
    provided_key = request.headers.get("X-API-Key", "")
    if not hmac.compare_digest(provided_key, API_KEY):
        return jsonify({"success": False, "message": "Unauthorized"}), 401

    data = request.get_json(silent=True)
    essay = data.get("essay") if isinstance(data, dict) else None

    if not isinstance(essay, str) or not essay.strip() or len(essay) > 15000:
        return jsonify({"success": False, "message": "Invalid essay."}), 400

    return jsonify({"success": True, "passages": guidance_passages(essay.strip())})


if __name__ == "__main__":

    app.run(
        host="127.0.0.1",
        port=5001,
        debug=False
    )
