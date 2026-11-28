# -*- coding: utf-8 -*-
"""Erzeugt 100 eindeutige Produktfotos (JPEG) für den Webshop-Seed."""
import math
import os

from PIL import Image, ImageDraw, ImageFont

OUT = os.path.join(os.path.dirname(__file__), "seed_photos")
W = H = 800

CATS = [
    ("Heizung", (198, 54, 32)),
    ("Sanitaer", (14, 116, 144)),
    ("Armaturen", (30, 96, 213)),
    ("Elektro", (202, 138, 4)),
    ("Lueftung", (13, 148, 136)),
    ("Pumpen", (67, 56, 202)),
    ("Speicher", (180, 83, 9)),
    ("Werkzeuge", (75, 85, 99)),
    ("Rohre", (21, 128, 61)),
    ("Zubehoer", (107, 114, 128)),
]


def font(size):
    for path in (
        r"C:\Windows\Fonts\arial.ttf",
        r"C:\Windows\Fonts\calibri.ttf",
        "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
    ):
        if os.path.isfile(path):
            return ImageFont.truetype(path, size)
    return ImageFont.load_default()


def make(n):
    cat_i = (n - 1) // 10
    name, col = CATS[cat_i]
    img = Image.new("RGB", (W, H), (244, 247, 252))
    d = ImageDraw.Draw(img)
    d.rectangle((0, 0, W, 88), fill=(11, 27, 58))
    d.rounded_rectangle((48, 120, 752, 760), 28, fill=(255, 255, 255), outline=(228, 233, 242), width=2)
    d.rectangle((48, 120, 64, 760), fill=col)
    cx, cy, r = 400, 340, 130 + (n % 8) * 3
    d.ellipse((cx - r + 10, cy - r + 14, cx + r + 10, cy + r + 14), fill=(230, 235, 242))
    d.ellipse((cx - r, cy - r, cx + r, cy + r), fill=col)
    hi = tuple(min(255, c + 55) for c in col)
    d.ellipse((cx - int(r * 0.62), cy - int(r * 0.62), cx + int(r * 0.62), cy + int(r * 0.62)), fill=hi)
    kind = n % 5
    if kind == 0:
        d.ellipse((cx - 42, cy - 70, cx + 42, cy + 10), fill=(255, 255, 255))
        d.ellipse((cx - 28, cy + 8, cx + 28, cy + 78), fill=(255, 255, 255))
    elif kind == 1:
        d.rounded_rectangle((cx - 22, cy - 90, cx + 22, cy + 90), 10, fill=(255, 255, 255))
        d.ellipse((cx - 36, cy - 110, cx + 36, cy - 40), fill=(255, 255, 255))
    elif kind == 2:
        d.rounded_rectangle((cx - 110, cy - 18, cx + 110, cy + 18), 12, fill=(255, 255, 255))
        d.rounded_rectangle((cx - 110, cy + 32, cx + 110, cy + 62), 12, fill=(255, 255, 255))
    elif kind == 3:
        d.rounded_rectangle((cx - 55, cy - 80, cx + 55, cy + 80), 40, fill=(255, 255, 255))
    else:
        for i in range(6):
            ang = i * math.pi / 3
            px = cx + int(math.cos(ang) * 58)
            py = cy + int(math.sin(ang) * 58)
            d.ellipse((px - 22, py - 14, px + 22, py + 14), fill=(255, 255, 255))
        d.ellipse((cx - 22, cy - 22, cx + 22, cy + 22), fill=col)

    f24 = font(26)
    f16 = font(18)
    f13 = font(15)
    d.text((40, 22), "MasterDesk Shop", fill=(255, 255, 255), font=f24)
    d.text((40, 52), name, fill=(180, 200, 230), font=f13)
    sku = "WS-100-%03d" % n
    d.text((80, 620), sku, fill=(11, 27, 58), font=f24)
    d.text((80, 662), "Musterartikel  ·  %s" % name, fill=(91, 107, 134), font=f16)
    d.rectangle((0, H - 40, W, H), fill=(11, 27, 58))
    d.text((40, H - 30), "CodeKreativ e.U  ·  Demo-Katalog", fill=(255, 255, 255), font=f13)
    return img


def main():
    os.makedirs(OUT, exist_ok=True)
    for n in range(1, 101):
        path = os.path.join(OUT, "ws100_%03d.jpg" % n)
        make(n).save(path, "JPEG", quality=86, optimize=True)
    print("OK 100 ->", OUT)


if __name__ == "__main__":
    main()
