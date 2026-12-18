#!/usr/bin/env python3
# -*- coding: utf-8 -*-
"""
receipt_ocr.py — распознавание текста чека и извлечение данных.
Использует ТОЛЬКО стандартную библиотеку Python (никаких pip-установок)
+ установленную программу Tesseract OCR:
https://github.com/UB-Mannheim/tesseract/wiki (при установке отметить Russian).

Запуск:
    python receipt_ocr.py "C:\path\receipt.jpg" [--tesseract PATH] [--lang rus+eng]

Результат: одна JSON-строка (UTF-8) в stdout:
    {"ok":true,"engine":"...","text":"...","fields":{"brand","model","store","warranty_months"}}
Коды выхода: 0 — успех, 2 — нет Tesseract, 3 — нет файла, 4 — текст не распознан.
"""
import argparse
import json
import os
import re
import shutil
import subprocess
import sys

# --- Словари предметной области ---
STORES = {
    "DNS":         ["dns", "днс", "dns-shop"],
    "М.Видео":     ["м.видео", "м видео", "мвидео", "mvideo", "мвм"],
    "Эльдорадо":   ["эльдорадо", "эльдорадо", "eldorado"],
    "Ситилинк":    ["ситилинк", "citilink"],
    "Технопарк":   ["технопарк", "technopark"],
    "Ozon":        ["ozon", "озон"],
    "Wildberries": ["wildberries", "вайлдберриз"],
}

BRANDS = {
    "Samsung": ["samsung", "самсунг"], "LG": ["lg", "лджи", "элджи", "goldstar"],
    "Bosch": ["bosch", "бош"], "Siemens": ["siemens", "сименс"],
    "Indesit": ["indesit", "индезит"], "Hotpoint": ["hotpoint"],
    "Ariston": ["ariston", "аристон"], "Beko": ["beko", "беко"],
    "Candy": ["candy", "канди"], "Haier": ["haier", "хайер"],
    "Hisense": ["hisense", "хайсенс"], "TCL": ["tcl"], "Sony": ["sony", "сони"],
    "Philips": ["philips", "филипс"], "Panasonic": ["panasonic", "панасоник"],
    "Sharp": ["sharp", "шарп"], "Toshiba": ["toshiba", "тошиба"],
    "Midea": ["midea", "мидеа"], "Gorenje": ["gorenje", "горенье"],
    "Electrolux": ["electrolux", "электролюкс"], "Zanussi": ["zanussi", "занусси"],
    "Whirlpool": ["whirlpool", "вирпул"], "ATLANT": ["atlant", "атлант"],
    "Бирюса": ["biryusa", "бирюса"], "POZIS": ["pozis", "позис"],
    "Vestel": ["vestel", "вестел"], "Redmond": ["redmond", "редмонд"],
    "Polaris": ["polaris", "поларис"], "Tefal": ["tefal", "тефаль", "тефал"],
    "Braun": ["braun", "браун"], "DeLonghi": ["delonghi", "делонги"],
    "Kenwood": ["kenwood", "кенвуд"], "Bork": ["bork", "борк"],
    "Xiaomi": ["xiaomi", "сяоми"], "Vitek": ["vitek", "витек"],
    "DEXP": ["dexp"], "Hiberg": ["hiberg"], "Weissgauff": ["weissgauff"],
    "Liebherr": ["liebherr", "либхер"], "Karcher": ["karcher", "керхер"],
}

TOKEN_RE = re.compile(r"[A-Z0-9][A-Z0-9\-/]{3,23}")


def find_tesseract(explicit: str):
    """Ищем tesseract: явный путь → PATH → стандартные папки Windows."""
    if explicit:
        if os.path.isfile(explicit):
            return explicit
        found = shutil.which(explicit)
        if found:
            return found
    found = shutil.which("tesseract")
    if found:
        return found
    for p in (r"C:\Program Files\Tesseract-OCR\tesseract.exe",
              r"C:\Program Files (x86)\Tesseract-OCR\tesseract.exe"):
        if os.path.isfile(p):
            return p
    return None


def ocr_text(tess: str, img: str, lang: str, psm: int) -> str:
    cmd = [tess, img, "stdout", "-l", lang, "--oem", "1", "--psm", str(psm)]
    flags = getattr(subprocess, "CREATE_NO_WINDOW", 0) if os.name == "nt" else 0
    p = subprocess.run(cmd, capture_output=True, timeout=120, creationflags=flags)
    return p.stdout.decode("utf-8", errors="replace")


def extract_store(low: str):
    best, best_score = None, 0
    for name, keys in STORES.items():
        score = sum(low.count(k) for k in keys)
        if score > best_score:
            best, best_score = name, score
    return best


def extract_brand(text: str):
    """Бренд, встречающийся раньше всех в тексте (строка товара, а не шапка)."""
    brand, brand_line, brand_col = None, -1, 10 ** 9
    for i, line in enumerate(text.splitlines()):
        ll = line.lower().replace("ё", "е")
        for name, aliases in BRANDS.items():
            for a in aliases:
                col = None
                if re.fullmatch(r"[a-z]{2,4}", a):          # короткие латинские — по границам слова
                    m = re.search(r"\b" + a + r"\b", ll)
                    if m:
                        col = m.start()
                else:
                    p = ll.find(a)
                    if p >= 0:
                        col = p
                if col is not None and (brand_line == -1 or i < brand_line
                                        or (i == brand_line and col < brand_col)):
                    brand, brand_line, brand_col = name, i, col
    return brand, brand_line


def is_model(tok: str) -> bool:
    tok = tok.strip("-/.")
    return (5 <= len(tok) <= 24
            and re.fullmatch(r"[A-Z0-9\-/]+", tok) is not None
            and re.search(r"\d", tok) is not None
            and len(re.findall(r"[A-Z]", tok)) >= 2)


def extract_model(text: str, brand_line: int):
    m = re.search(r"модель\s*[:\-]?\s*([A-Za-z0-9][A-Za-z0-9\-/.]{3,23})", text, re.I)
    if m:
        return m.group(1).upper().strip("-/.")
    if brand_line < 0:
        return None
    lines = text.splitlines()
    for line in lines[brand_line:brand_line + 3]:
        for tok in TOKEN_RE.findall(line):
            if is_model(tok):
                return tok.strip("-/")
    return None


def extract_warranty(low: str):
    m = re.search(r"гарант[^\n]{0,40}?(\d{1,3})\s*мес", low)
    if m:
        wm = int(m.group(1))
    else:
        m = re.search(r"гарант[^\n]{0,40}?(\d{1,2})\s*(?:год|года|лет)", low)
        if m:
            wm = int(m.group(1)) * 12
        else:
            m = re.search(r"гарант[^\n]{0,20}?мес[^\n]{0,12}?(\d{1,3})", low)
            if m:
                wm = int(m.group(1))
            else:
                m = re.search(r"(\d{1,3})\s*мес[^\n]{0,20}?гарант", low)
                wm = int(m.group(1)) if m else None
    if wm is not None and not (1 <= wm <= 120):
        wm = None
    return wm


def emit(obj: dict, code: int):
    sys.stdout.buffer.write(json.dumps(obj, ensure_ascii=False).encode("utf-8"))
    sys.exit(code)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("image")
    ap.add_argument("--tesseract", default="")
    ap.add_argument("--lang", default="rus+eng")
    a = ap.parse_args()

    out = {"ok": False, "engine": "python+tesseract", "text": "",
           "fields": {"brand": None, "model": None, "store": None, "warranty_months": None},
           "error": None}
    try:
        if not os.path.isfile(a.image):
            out["error"] = "Файл изображения не найден"
            emit(out, 3)
        tess = find_tesseract(a.tesseract)
        if not tess:
            out["error"] = "Tesseract OCR не найден. Установите его или укажите --tesseract"
            emit(out, 2)

        text = ocr_text(tess, a.image, a.lang, 6)
        if len(text.strip()) < 20:                      # мало текста — пробуем другой режим сегментации
            t2 = ocr_text(tess, a.image, a.lang, 3)
            if len(t2.strip()) > len(text.strip()):
                text = t2
        if not text.strip():
            out["error"] = "Текст на изображении не распознан"
            emit(out, 4)

        low = text.lower().replace("ё", "е")
        brand, bline = extract_brand(text)
        out["fields"] = {
            "brand": brand,
            "model": extract_model(text, bline),
            "store": extract_store(low),
            "warranty_months": extract_warranty(low),
        }
        out["text"] = text
        out["ok"] = True
        emit(out, 0)
    except subprocess.TimeoutExpired:
        out["error"] = "Таймаут распознавания"
        emit(out, 4)
    except Exception as e:  # noqa: BLE001
        out["error"] = str(e)
        emit(out, 1)


if __name__ == "__main__":
    main()