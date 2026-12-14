import ollama
import chromadb

from config import (
    DB_DIR,
    COLLECTION_NAME,
    EMBED_MODEL,
    OLLAMA_URL,
    TOP_K
)

embedding_client = ollama.Client(host=OLLAMA_URL, timeout=20)

client = chromadb.PersistentClient(
    path=str(DB_DIR)
)

collection = client.get_collection(
    name=COLLECTION_NAME
)


# 1. Generate query embedding
def generate_query_embedding(query):

    response = embedding_client.embed(
        model=EMBED_MODEL,
        input="search_query: " + query
    )

    return response["embeddings"][0]


# 2. Retrieve relevant documents
def retrieve_documents(query, top_k=TOP_K):

    count = collection.count()

    if count == 0:
        return []

    query_embedding = generate_query_embedding(
        query
    )

    results = collection.query(
        query_embeddings=[query_embedding],
        n_results=min(top_k, count),
        include=[
            "documents",
            "metadatas",
            "distances"
        ]
    )

    retrieved_documents = []

    for index, document in enumerate(
        results["documents"][0]
    ):

        retrieved_documents.append({

            "text": document,

            "source":
                results["metadatas"][0][index]["source"],

            "distance":
                results["distances"][0][index]
        })

    return retrieved_documents


# 3. Test retrieval independently
if __name__ == "__main__":

    query = input("Enter search query: ")

    documents = retrieve_documents(query)

    for index, document in enumerate(documents):

        print(f"\nResult {index + 1}")
        print(f"Source: {document['source']}")
        print(f"Distance: {document['distance']:.4f}")
        print(document["text"])
