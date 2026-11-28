#!/usr/bin/env python3
"""Korrigiert Mojibake in PoolShopDatabaseUpdates.php (Quelltext)."""
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
path = ROOT / "db" / "PoolShopDatabaseUpdates.php"
text = path.read_text(encoding="utf-8")

replacements = [
    ("ÃƒÂ¤", "ä"), ("ÃƒÂ¶", "ö"), ("ÃƒÂ¼", "ü"),
    ("Ãƒâ€ž", "Ä"), ("Ãƒâ€“", "Ö"), ("ÃƒÅ“", "Ü"), ("ÃƒÅ¸", "ß"),
    ("Ã¤", "ä"), ("Ã¶", "ö"), ("Ã¼", "ü"),
    ("Ã„", "Ä"), ("Ã–", "Ö"), ("Ãœ", "Ü"), ("ÃŸ", "ß"),
    ("Ã—", "×"),
    ("â‚¬", "€"), ("â€“", "–"), ("â€”", "—"),
    ("â€ž", "„"), ("â€œ", "\u201c"), ("â€\u009d", "\u201d"),
    ("Â·", "·"), ("mÂ³", "m³"),
    ("Â ", " "), ("Â", ""),
]

for old, new in replacements:
    text = text.replace(old, new)

path.write_text(text, encoding="utf-8")
remaining = text.count("Ã") + text.count("â€")
print(f"Fixed {path.name}, remaining suspicious markers: {remaining}")
