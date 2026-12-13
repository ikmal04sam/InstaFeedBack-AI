import os
import hmac

from flask import Flask, request, jsonify
from rag import analyze_essay

app = Flask(__name__)

app.config["MAX_CONTENT_LENGTH"] = 1024 * 1024

API_KEY = os.environ["RAG_API_KEY"]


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


if __name__ == "__main__":

    app.run(
        host="127.0.0.1",
        port=5001,
        debug=False
    )