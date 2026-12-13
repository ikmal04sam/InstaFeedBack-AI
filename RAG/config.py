from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent

KNOWLEDGE_DIR = BASE_DIR / "knowledge"
DB_DIR = BASE_DIR / "vector_db"

COLLECTION_NAME = "essay_knowledge"

# Replace with your actual fine-tuned model name
LLM_MODEL = "llama3.1:8b"

EMBED_MODEL = "nomic-embed-text"

CHUNK_SIZE = 250
CHUNK_OVERLAP = 50

TOP_K = 3