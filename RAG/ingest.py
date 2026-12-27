import ollama
import chromadb

from pypdf import PdfReader

from config import (
    KNOWLEDGE_DIR,
    DB_DIR,
    COLLECTION_NAME,
    EMBED_MODEL,
    CHUNK_SIZE,
    CHUNK_OVERLAP
)


# 1. Initialize ChromaDB
client = chromadb.PersistentClient(
    path=str(DB_DIR)
)

collection = client.get_or_create_collection(
    name=COLLECTION_NAME,
    metadata={"hnsw:space": "cosine"}
)


# 2. Read document
def read_document(file_path):

    if file_path.suffix.lower() == ".pdf":

        reader = PdfReader(file_path)

        return "\n".join(
            page.extract_text() or ""
            for page in reader.pages
        )

    elif file_path.suffix.lower() == ".txt":

        return file_path.read_text(
            encoding="utf-8"
        )

    return ""


# 3. Split document into chunks
def chunk_text(text):

    words = text.split()

    chunks = []

    step = CHUNK_SIZE - CHUNK_OVERLAP

    for start in range(0, len(words), step):

        end = start + CHUNK_SIZE

        chunk = " ".join(words[start:end])

        chunks.append(chunk)

        if end >= len(words):
            break

    return chunks


# 4. Generate embeddings
def generate_embedding(text):

    response = ollama.embed(
        model=EMBED_MODEL,
        input="search_document: " + text
    )

    return response["embeddings"][0]


# 5. Process knowledge base
def ingest_documents():

    KNOWLEDGE_DIR.mkdir(
        parents=True,
        exist_ok=True
    )

    files = [
        file for file in KNOWLEDGE_DIR.iterdir()
        if file.suffix.lower() in [".pdf", ".txt"]
    ]

    if not files:
        print("No documents found.")
        return

    total_chunks = 0

    for file_path in files:

        print(f"\nProcessing: {file_path.name}")

        text = read_document(file_path)

        if not text.strip():
            print("Empty document. Skipping.")
            continue

        chunks = chunk_text(text)

        # Remove previous chunks of this document
        collection.delete(
            where={"source": file_path.name}
        )

        for index, chunk in enumerate(chunks):

            embedding = generate_embedding(chunk)

            collection.upsert(
                ids=[f"{file_path.name}_{index}"],
                documents=[chunk],
                embeddings=[embedding],
                metadatas=[{
                    "source": file_path.name,
                    "chunk": index
                }]
            )

            total_chunks += 1

            print(f"Stored chunk {index + 1}")

    print("\nIngestion completed.")
    print(f"Processed chunks: {total_chunks}")
    print(f"Database records: {collection.count()}")


if __name__ == "__main__":
    ingest_documents()