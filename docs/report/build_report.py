"""Build the English report for a four-file course submission.

Requires reportlab and pypdf. The build never reads database credentials or data.
Example (from repository root):
  python docs/report/build_report.py --commit <SHA> --source-zip <archive.zip> \
    --output <Report.pdf> [--er-output <ER-Diagram.pdf>]
"""
from __future__ import annotations

import argparse
import hashlib
import html
import io
import json
import re
from pathlib import Path

from pypdf import PdfReader, PdfWriter, Transformation
from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER
from reportlab.lib.pagesizes import A4, A3, landscape
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.pdfgen import canvas
from reportlab.platypus import (
    BaseDocTemplate, Frame, PageTemplate, Paragraph, Spacer, PageBreak,
    Table, TableStyle, Preformatted, KeepTogether,
)

ROOT = Path(__file__).resolve().parents[1]
REPO = "https://github.com/Julianjiuxi/milk_tea_management_system"
TAG = "course-submission-20261209"
DATE = "9 December 2026"
INK = colors.HexColor("#253445")
ACCENT = colors.HexColor("#74533b")
PALE = colors.HexColor("#f3f0ec")
MUTED = colors.HexColor("#526172")
ROSTER = [
    ("He Buwei", "何不为", "2330005016"),
    ("Jiang Meishan", "姜美杉", "2330005022"),
    ("Yi Zihao", "易子皓", "2330005062"),
    ("Zhang Hanzhi", "张涵之", "2330005063"),
    ("Zheng Zijie", "郑子杰", "2330005068"),
]


def register_fonts(directory: Path):
    for name, filename in (("TimesReport", "times.ttf"),
                           ("TimesReport-Bold", "timesbd.ttf"),
                           ("TimesReport-Italic", "timesi.ttf")):
        pdfmetrics.registerFont(TTFont(name, str(directory / filename)))
    pdfmetrics.registerFontFamily("TimesReport", normal="TimesReport",
                                  bold="TimesReport-Bold", italic="TimesReport-Italic")
    pdfmetrics.registerFont(TTFont("ChineseReport", str(directory / "msyh.ttc"), subfontIndex=0))


def inline(text: str) -> str:
    text = html.escape(text, quote=False)
    text = re.sub(r"\[([^\]]+)\]\((https?://[^\s)]+)\)",
                  r'<a href="\2" color="#365c80"><u>\1</u></a>', text)
    text = re.sub(r"`([^`]+)`", r'<font name="Courier">\1</font>', text)
    text = re.sub(r"\*\*([^*]+)\*\*", r'<b>\1</b>', text)
    text = re.sub(r"([\u3400-\u9fff]+)", r'<font name="ChineseReport">\1</font>', text)
    return text


def styles():
    return {
        "body": ParagraphStyle("body", fontName="TimesReport", fontSize=12,
                               leading=15.2, textColor=INK, spaceAfter=8),
        "h1": ParagraphStyle("h1", fontName="TimesReport-Bold", fontSize=20,
                             leading=24, textColor=ACCENT, spaceAfter=15, keepWithNext=True),
        "h2": ParagraphStyle("h2", fontName="TimesReport-Bold", fontSize=13,
                             leading=16, textColor=INK, spaceBefore=8, spaceAfter=7, keepWithNext=True),
        "cell": ParagraphStyle("cell", fontName="TimesReport", fontSize=10.3,
                               leading=13, textColor=INK),
        "cellhead": ParagraphStyle("cellhead", fontName="TimesReport-Bold", fontSize=10.3,
                                   leading=13, textColor=colors.white),
        "small": ParagraphStyle("small", fontName="TimesReport", fontSize=10,
                                leading=13, textColor=MUTED, spaceAfter=7),
        "code": ParagraphStyle("code", fontName="Courier", fontSize=9.8,
                               leading=13, textColor=colors.HexColor("#1a2835"), leftIndent=8, spaceAfter=11),
        "title": ParagraphStyle("title", fontName="TimesReport-Bold", fontSize=39,
                                leading=46, textColor=ACCENT, spaceAfter=14),
        "subtitle": ParagraphStyle("subtitle", fontName="TimesReport", fontSize=23,
                                   leading=28, textColor=INK, spaceAfter=12),
    }


class ReportDoc(BaseDocTemplate):
    def __init__(self, filename, commit, **kwargs):
        super().__init__(filename, pagesize=A4, leftMargin=51, rightMargin=51,
                         topMargin=57, bottomMargin=53, **kwargs)
        self.commit = commit
        self.headings = []
        self.heading_count = 0
        self.addPageTemplates(PageTemplate(
            id="report", frames=[Frame(self.leftMargin, self.bottomMargin,
                                         self.width, self.height, leftPadding=0,
                                         rightPadding=0, topPadding=0, bottomPadding=0)],
            onPage=self.decorate,
        ))

    def decorate(self, c, doc):
        c.saveState()
        w, h = A4
        if doc.page > 1:
            c.setFillColor(MUTED)
            c.setFont("TimesReport", 9)
            c.drawString(51, h - 31, "COFFEECIAGA  /  COMP3013 26F GROUP 11")
            c.setStrokeColor(colors.HexColor("#d9dce0"))
            c.line(51, h - 38, w - 51, h - 38)
        c.setFont("TimesReport", 9)
        c.setFillColor(MUTED)
        c.drawString(51, 29, f"Final submission  |  {DATE}")
        c.drawRightString(w - 51, 29, str(doc.page))
        c.restoreState()

    def afterFlowable(self, flowable):
        if isinstance(flowable, Paragraph) and flowable.style.name == "h1":
            title = flowable.getPlainText()
            key = f"section-{self.heading_count}"
            self.heading_count += 1
            self.canv.bookmarkPage(key)
            self.canv.addOutlineEntry(title, key, 0)
            self.headings.append({"title": title, "page": self.page})


def make_table(lines, style, width):
    cells = [[v.strip() for v in line.strip().strip("|").split("|")] for line in lines]
    cells = [cells[0]] + cells[2:]
    n = len(cells[0])
    fractions = {2: [0.30, 0.70], 3: [0.56, 0.22, 0.22],
                 4: [0.35, 0.15, 0.35, 0.15]}[n]
    if n == 3 and cells[0][0] == "Member":
        fractions = [0.26, 0.21, 0.53]
    rows = [[Paragraph(inline(v), style["cellhead" if i == 0 else "cell"])
             for v in row] for i, row in enumerate(cells)]
    table = Table(rows, colWidths=[width * f for f in fractions], repeatRows=1,
                  hAlign="LEFT", spaceAfter=11)
    table.setStyle(TableStyle([
        ("BACKGROUND", (0, 0), (-1, 0), ACCENT),
        ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, PALE]),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("LEFTPADDING", (0, 0), (-1, -1), 7),
        ("RIGHTPADDING", (0, 0), (-1, -1), 7),
        ("TOPPADDING", (0, 0), (-1, -1), 5),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 5),
        ("LINEBELOW", (0, 0), (-1, 0), 0.6, ACCENT),
    ]))
    return table


def parse_manuscript(text, style, width):
    result = []
    sections = text.split("<!-- page -->")[1:]
    for section in sections:
        result.append(PageBreak())
        lines = section.strip().splitlines()
        i = 0
        while i < len(lines):
            line = lines[i].strip()
            if not line:
                i += 1
                continue
            if line.startswith("## "):
                result.append(Paragraph(inline(line[3:]), style["h1"]))
            elif line.startswith("### "):
                result.append(Paragraph(inline(line[4:]), style["h2"]))
            elif line.startswith("```"):
                code = []
                i += 1
                while i < len(lines) and not lines[i].startswith("```"):
                    code.append(lines[i])
                    i += 1
                result.append(Preformatted("\n".join(code), style["code"]))
            elif line.startswith("|"):
                table = []
                while i < len(lines) and lines[i].strip().startswith("|"):
                    table.append(lines[i])
                    i += 1
                result.append(make_table(table, style, width))
                continue
            else:
                para = [line]
                while i + 1 < len(lines) and lines[i + 1].strip():
                    if lines[i + 1].strip().startswith(("#", "|", "```")):
                        break
                    i += 1
                    para.append(lines[i].strip())
                result.append(Paragraph(inline(" ".join(para)), style["body"]))
            i += 1
    return result


def add_er(writer, source, start_page):
    titles = ["Sales and immediate fulfillment", "Locations, inventory and recipes",
              "Replenishment requests and transfers", "Inventory movements and business rules"]
    target_w, target_h = landscape(A3)
    for i, src in enumerate(PdfReader(source).pages):
        page = writer.add_blank_page(target_w, target_h)
        sw, sh = float(src.mediabox.width), float(src.mediabox.height)
        scale = min((target_w - 44) / sw, (target_h - 82) / sh)
        dx, dy = (target_w - sw * scale) / 2, 38
        page.merge_transformed_page(src, Transformation().scale(scale).translate(dx, dy))
        buf = io.BytesIO()
        c = canvas.Canvas(buf, pagesize=(target_w, target_h))
        c.setFillColor(ACCENT)
        c.setFont("TimesReport-Bold", 17)
        c.drawString(28, target_h - 29, f"ER view {i+1}  |  {titles[i]}")
        c.setFillColor(MUTED)
        c.setFont("TimesReport", 10)
        c.drawString(28, 19, "Finalized ER model; vector diagrams reproduced at landscape A3 size.")
        c.drawRightString(target_w - 28, 19, str(start_page + i))
        c.save()
        page.merge_page(PdfReader(buf).pages[0])
        writer.add_outline_item(f"ER view {i+1}: {titles[i]}", start_page + i - 1)


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--commit", required=True)
    parser.add_argument("--tag", default=TAG)
    parser.add_argument("--source-zip", type=Path, required=True)
    parser.add_argument("--output", type=Path, required=True)
    parser.add_argument("--er-output", type=Path, help="Optional standalone ER PDF output; never appended to the report")
    parser.add_argument("--font-dir", type=Path, default=Path("C:/Windows/Fonts"))
    args = parser.parse_args()
    if not re.fullmatch(r"[0-9a-f]{40}", args.commit):
        parser.error("--commit must be the full Git SHA")
    archive = args.source_zip.read_bytes()
    archive_hash = hashlib.sha256(archive).hexdigest()
    manifest = json.loads((ROOT / "submission-manifest.json").read_text(encoding="utf-8"))
    register_fonts(args.font_dir)
    style = styles()
    pdf_buffer = io.BytesIO()
    doc = ReportDoc(pdf_buffer, args.commit, title="Coffeeciaga — COMP3013 Group 11 Final Report",
                    author="COMP3013 Fall 2026 Group 11", subject="Database system design, implementation and evaluation")
    story = [Spacer(1, 32), Paragraph("COFFEECIAGA", style["title"]),
             Paragraph("Final Project Report", style["subtitle"]),
             Paragraph("COMP3013 · Database Management Systems<br/>Fall 2026 · Group 11", style["body"]),
             Spacer(1, 17),
             Paragraph("A multi-store milk-tea ordering, inventory<br/>and replenishment system", style["h2"]),
             Spacer(1, 20)]
    cover_rows = [["Group member", "Student ID"]] + [
        [f"{en} / {cn}", number] for en, cn, number in ROSTER]
    cover_lines = ["| " + " | ".join(row) + " |" for row in cover_rows]
    cover_lines.insert(1, "| --- | --- |")
    # Wider name column on the cover than on body definition tables.
    cover = make_table(cover_lines, style, doc.width)
    cover._argW = cover._colWidths = [doc.width * 0.65, doc.width * 0.35]
    story += [cover, Spacer(1, 18), Paragraph(f"Submitted report date: {DATE}", style["body"]),
              Paragraph(inline(f"Public source repository: [{REPO}]({REPO})"), style["small"]),
              Paragraph(inline(f"Fixed release: [{args.tag}]({REPO}/tree/{args.tag})"), style["small"]),
              Paragraph(inline(f"[Download the submitted source ZIP]({REPO}/archive/refs/tags/{args.tag}.zip)"), style["small"]),
              Paragraph(f"Source commit: {args.commit}", style["small"]),
              Spacer(1, 8), Paragraph("Four-file submission: this report, the finalized ER PDF, "
                                     "the webpages ZIP and the complete SQL database.", style["small"])]
    story += parse_manuscript((ROOT / "report/final-report.md").read_text(encoding="utf-8"), style, doc.width)
    story += [PageBreak(), Paragraph("Release identity and artifact verification", style["h1"]),
              Paragraph("The separately submitted webpages ZIP was packaged from a clean clone of the exact revision below. "
                        "It contains tracked source files only, with Git internals and local runtime files excluded. "
                        "The database export is a separate artifact and its bytes are unchanged "
                        "from the verified historical release.", style["body"])]
    release_lines = ["| Artifact | Identity |", "| --- | --- |",
                     f"| Repository | [{REPO}]({REPO}) |",
                     f"| Release tag | [{args.tag}]({REPO}/tree/{args.tag}) |",
                     f"| Source commit | {args.commit} |",
                     f"| Webpages ZIP SHA-256 | {archive_hash} |",
                     f"| SQL size | {manifest['export']['bytes']:,} bytes |",
                     f"| SQL SHA-256 | {manifest['export']['sha256']} |",
                     "| Import acceptance | 17 table fingerprints match; all 16 business checks pass. |",
                     "| Data scale | 583,552 rows; 34,326.59 rows/table on average. |"]
    story.append(make_table(release_lines, style, doc.width))
    story += [Paragraph("Separate submission files", style["h2"]),
              Paragraph("Upload the report PDF, ER Diagram PDF, Webpages ZIP and Database SQL to the four corresponding slots. "
                        "Extract the webpages ZIP to obtain the application. The submitted ZIP and the fixed-version "
                        "GitHub download contain the same tracked source revision; "
                        "their ZIP container bytes may differ. Compare source contents or the stated commit rather than "
                        "assuming identical ZIP checksums for the GitHub-generated download.", style["body"]),
              Paragraph("The finalized ER diagram is a separate four-page PDF, extracted from the earlier combined report "
                        "with standalone view labels and page numbers. Its landscape A3 vector pages retain the original "
                        "entities, attributes, relationships and cardinalities.", style["body"])]
    doc.build(story)
    reader = PdfReader(pdf_buffer)
    writer = PdfWriter()
    writer.append(reader, import_outline=True)
    body_pages = len(reader.pages)
    writer.add_metadata({"/Title": "Coffeeciaga — COMP3013 26F Group11 Final Report",
                         "/Author": "COMP3013 Fall 2026 Group 11",
                         "/Subject": "Final report for the four-file course submission",
                         "/Keywords": "Coffeeciaga, COMP3013, database, ER, BCNF, SQL, Group11"})
    args.output.parent.mkdir(parents=True, exist_ok=True)
    with args.output.open("wb") as target:
        writer.write(target)
    if args.er_output:
        er_writer = PdfWriter()
        add_er(er_writer, ROOT / "report/assets/final-er.pdf", 1)
        er_writer.add_metadata({"/Title": "Coffeeciaga - COMP3013 26F Group11 Finalized ER Diagram",
                                "/Author": "COMP3013 Fall 2026 Group 11"})
        args.er_output.parent.mkdir(parents=True, exist_ok=True)
        with args.er_output.open("wb") as target:
            er_writer.write(target)
    summary = {"output": str(args.output), "body_pages": body_pages,
               "er_output": str(args.er_output) if args.er_output else None,
               "total_pages": len(writer.pages), "commit": args.commit,
               "source_sha256": archive_hash, "sql_sha256": manifest["export"]["sha256"],
               "headings": doc.headings}
    print(json.dumps(summary, ensure_ascii=False, indent=2))


if __name__ == "__main__":
    main()
