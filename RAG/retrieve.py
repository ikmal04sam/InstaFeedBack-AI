import ollama
import chromadb

from config import (
    DB_DIR,
    COLLECTION_NAME,
    EMBED_MODEL,
    OLLAMA_URL,
    TOP_K
)

embedding_client = ollama.Client(host=OLLAMA_URL, timeout=90)

client = chromadb.PersistentClient(
    path=str(DB_DIR)
)

collection = client.get_collection(
    name=COLLECTION_NAME
)


def retrieve_batch(queries, top_k=TOP_K):
    """Embed all categories in one request, preserving the order of the queries."""
    count = collection.count()
    if not queries or not count:
        return [[] for _ in queries]

    vectors = embedding_client.embed(
        model=EMBED_MODEL,
        input=["search_query: " + query for query in queries],
    )["embeddings"]
    if len(vectors) != len(queries):
        raise ValueError("Incomplete batch of query embeddings")

    results = collection.query(
        query_embeddings=vectors,
        n_results=min(top_k, count),
        include=["documents", "metadatas", "distances"],
    )
    return [
        [
            {
                "text": text,
                "source": results["metadatas"][i][j]["source"],
                "chunk": results["metadatas"][i][j].get("chunk"),
                "distance": results["distances"][i][j],
            }
            for j, text in enumerate(documents)
        ]
        for i, documents in enumerate(results["documents"])
    ]


def retrieve_documents(query, top_k=TOP_K):
    return retrieve_batch([query], top_k)[0]


# Test retrieval independently
if __name__ == "__main__":

    query = input("Enter search query: ")

    documents = retrieve_documents(query)

    for index, document in enumerate(documents):

        print(f"\nResult {index + 1}")
        print(f"Source: {document['source']}")
        print(f"Distance: {document['distance']:.4f}")
        print(document["text"])
