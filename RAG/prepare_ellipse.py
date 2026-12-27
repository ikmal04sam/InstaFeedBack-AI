"""Rebuild the 30-case ELLIPSE pilot from the authors' training split.

Source: Crossley et al. (2023), https://github.com/scrosseye/ELLIPSE-Corpus
CC BY 4.0, https://creativecommons.org/licenses/by/4.0/
Subset and field selection only. No text editing or score conversion.
"""

import argparse
import csv
import json
import random
from pathlib import Path

PRIVATE = Path(__file__).resolve().parents[1] / "storage" / "app" / "private"
SCORES = ("Overall", "Cohesion", "Syntax", "Vocabulary", "Phraseology", "Grammar", "Conventions")


def select(rows, holdout=False):
    rng = random.Random(20261226 if holdout else 20261225)
    sample = []
    groups = [(1, 2.5, 4), (3, 3.5, 4), (4, 4, 2), (4.5, 5, 2)] if holdout else [(1, 2.5, 10), (3, 3.5, 10), (4, 5, 10)]
    for low, high, size in groups:
        group = [
            row for row in rows
            if row["Overall"] and low <= float(row["Overall"]) <= high
            and 250 <= len(row["full_text"].split()) <= 550
            and all(row[key] and 1 <= float(row[key]) <= 5 for key in SCORES)
        ]
        rng.shuffle(group)
        topics = set()
        for row in group:
            if row["prompt"] in topics:
                continue
            topics.add(row["prompt"])
            sample.append({
                "id": row["text_id_kaggle"],
                "topic": row["prompt"],
                "content": row["full_text"],
                "ellipse_scores": {key: float(row[key]) for key in SCORES},
            })
            if len(topics) == size:
                break
        if len(topics) != size:
            raise ValueError("Too few eligible topics in a rating group")
    if any(len({row[key] for row in sample}) != sum(g[2] for g in groups) for key in ("id", "content")):
        raise ValueError("Duplicate pilot essays")
    rng.shuffle(sample)
    return sample


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("--holdout", action="store_true")
    args = parser.parse_args()
    with (PRIVATE / "ELLIPSE_Final_github_train.csv").open(encoding="utf-8-sig", newline="") as source:
        rows = list(csv.DictReader(source))
    target = PRIVATE / "ellipse-pilot-30.json"
    if args.holdout:
        pilot = json.loads(target.read_text(encoding="utf-8"))
        ids = {case["id"] for case in pilot}
        texts = {case["content"].strip() for case in pilot}
        rows = [r for r in rows if r["text_id_kaggle"] not in ids and r["full_text"].strip() not in texts]
        target = PRIVATE / "ellipse-holdout-12.json"
    cases = select(rows, args.holdout)
    if target.exists():
        if json.loads(target.read_text(encoding="utf-8")) != cases:
            raise SystemExit("Existing sample differs. No files changed.")
        print(f"Verified {len(cases)} cases against the training split.")
    else:
        with target.open("x", encoding="utf-8") as output:
            json.dump(cases, output, ensure_ascii=False, indent=2)
        print(f"Created {target.name}")
