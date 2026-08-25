#!/usr/bin/env python3
"""Extract Fenix MS Project paste from agent transcript and write TSV."""
import json
from pathlib import Path

TRANSCRIPT = Path(
    "/mnt/c/Users/Marijana.Filipovic/.cursor/projects/"
    "wsl-localhost-Ubuntu-home-marijana-collision/agent-transcripts/"
    "5925e6a8-f2c4-4175-9627-690c91b08198/5925e6a8-f2c4-4175-9627-690c91b08198.jsonl"
)
OUT = Path(__file__).resolve().parent / "fenix_ms_project_paste.tsv"

with TRANSCRIPT.open(encoding="utf-8") as f:
    for i, line in enumerate(f, 1):
        if i != 1933:
            continue
        obj = json.loads(line)
        text = obj["message"]["content"][0]["text"]
        if "<user_query>" in text:
            text = text.split("<user_query>", 1)[1]
        if "</user_query>" in text:
            text = text.split("</user_query>", 1)[0]
        # Drop intro before header
        marker = "Task name"
        idx = text.find(marker)
        if idx >= 0:
            text = text[idx:]
        OUT.write_text(text.strip() + "\n", encoding="utf-8")
        print(f"Wrote {OUT} ({len(text.splitlines())} lines)")
        break
    else:
        raise SystemExit("line 1933 not found")
