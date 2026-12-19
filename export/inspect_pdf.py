"""Check PDF features locally and optionally prepare simple tagged text.

Copyright 2026 Andreas Giesen <andreas@108design.com>
SPDX-License-Identifier: GPL-3.0-or-later
"""

import json
import logging
import os
import sys
import time

MAX_PAGES = 500
MAX_TEXT = 250000
MAX_BLOCKS = 5000


def marked_text(page):
    """Only accept unambiguous, page-local marked runs in simple text PDFs."""
    stack, runs = [], {}

    def before(op, args, cm, tm):
        if op == b"BDC":
            key = args[1].get("/MCID")
            if stack or not isinstance(key, int) or key in runs:
                raise ValueError
            stack.append(key)
            runs[key] = []
        elif op == b"EMC":
            stack.pop()
        elif op in (b"BMC", b"Do", b"INLINE IMAGE", b"sh", b"gs") or (op == b"Tr" and args[0] != 0):
            raise ValueError

    def text(value, cm, tm, font, size):
        if value.strip():
            if not stack:
                raise ValueError
            runs[stack[-1]].append(value)

    plain = page.extract_text(visitor_operand_before=before, visitor_text=text)
    if stack or not plain.strip() or len(plain) > MAX_TEXT:
        raise ValueError
    return {key: "".join(values).strip() for key, values in runs.items()}


def reading(reader, root):
    """Follow explicit structure order. Do not invent headings or flatten unsupported objects."""
    if "/OCProperties" in root or "/AcroForm" in root:
        raise ValueError
    runs, pages = {}, {}
    length = nodes = 0
    for page in reader.pages:
        if "/Annots" in page:
            raise ValueError
        pageid = page.indirect_reference.idnum
        if pageid in pages:
            raise ValueError
        pages[pageid] = []
        for key, text in marked_text(page).items():
            length += len(text)
            if length > MAX_TEXT or len(runs) >= MAX_BLOCKS or not text:
                raise ValueError
            runs[(pageid, key)] = text

    def visit(item, page=None, role=None, depth=0):
        nonlocal nodes
        nodes += 1
        if depth > 40 or nodes > 20000:
            raise ValueError
        item = item.get_object()
        if isinstance(item, list):
            for entry in item:
                visit(entry, page, role, depth + 1)
        elif isinstance(item, int):
            if not role:
                raise ValueError
            pages[page].append([role, runs.pop((page, item))])
        else:
            if "/Pg" in item:
                page = item.raw_get("/Pg").idnum
            tag = item.get("/S")
            if tag in ("/P", "/H1", "/H2", "/H3", "/H4", "/H5", "/H6"):
                role = tag[1:]
            elif tag not in ("/Document", "/Sect", "/Part", "/Div", "/Span"):
                raise ValueError
            visit(item["/K"], page, role, depth + 1)

    visit(root["/StructTreeRoot"]["/K"])
    if runs or not pages or not all(pages.values()):
        raise ValueError
    return {"lang": str(root.get("/Lang", ""))[:50], "pages": list(pages.values())}


def inspect(path, prepare):
    from pypdf import PdfReader

    deadline = time.monotonic() + 16
    reader = PdfReader(path)
    if reader.is_encrypted and not reader.decrypt(""):
        return {"status": "locked"}
    root = reader.trailer["/Root"]
    tree = root.get("/StructTreeRoot")
    info = root.get("/MarkInfo")
    marked = info.get_object().get("/Marked") if info else None
    language = root.get("/Lang")
    title = (reader.metadata or {}).get("/Title")
    children = tree.get_object().get("/K") if tree else None
    facts = {
        "title": isinstance(title, str) and bool(title.strip()),
        "language": isinstance(language, str) and bool(language.strip()),
        "structure": bool(children),
        "marked": getattr(marked, "value", marked) is True,
        "pages": len(reader.pages), "checked": 0, "empty": [],
    }
    if not facts["pages"]:
        return {"status": "failed"}
    for index in range(min(MAX_PAGES, facts["pages"])):
        if time.monotonic() >= deadline:
            break
        try:
            if not reader.pages[index].extract_text().strip():
                facts["empty"].append(index + 1)
            facts["checked"] += 1
        except Exception:
            break
    complete = facts["checked"] == facts["pages"]
    result = {"status": "complete" if complete else "partial", "findings": facts}
    if prepare and complete and facts["structure"] and facts["marked"] and not facts["empty"]:
        try:
            result["reading"] = reading(reader, root)
        except Exception:
            pass  # Unsupported structure. Never publish fragments or guess the missing text.
    return result


if __name__ == "__main__":
    logging.disable(logging.CRITICAL)
    if os.name == "posix":
        import resource

        resource.setrlimit(resource.RLIMIT_CPU, (23, 24))
        resource.setrlimit(resource.RLIMIT_AS, (768 << 20, 768 << 20))
    try:
        result = inspect(sys.argv[1], sys.argv[3] == "reading")
    except ImportError:
        result = {"status": "unavailable"}
    except Exception:
        result = {"status": "failed"}
    with open(sys.argv[2], "w", encoding="utf-8") as output:
        json.dump(result, output, ensure_ascii=False)
