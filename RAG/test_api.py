import requests
import json
import os

URL = "http://127.0.0.1:5001/api/analyze"

essay = """
Education is important for every student.
It help students to gain knowledge and develop their skills.

Yesterday, I go to the library to study with my friends.
We discussed about our assignment and completed our work.

In conclusion, education plays an important role
in improving people's lives.
"""

response = requests.post(
    URL,
    headers={
        "X-API-Key": os.environ["RAG_API_KEY"]
    },
    json={
        "essay": essay
    },
    timeout=300
)

print("Status Code:", response.status_code)

print(
    json.dumps(
        response.json(),
        indent=4,
        ensure_ascii=False
    )
)