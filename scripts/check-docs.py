"""Offline checks for the assessment material. Requires PyYAML and PyMuPDF."""

from pathlib import Path
import re
import yaml
import fitz

root = Path(__file__).resolve().parents[1]
spec = yaml.safe_load((root / "docs/openapi.yaml").read_text())
verbs = {"get", "post", "patch", "put", "delete"}


def canonical(path):
    return re.sub(r"{[^}]+}", "{}", path)


declared = set()
for route in ("api", "web"):
    text = (root / f"routes/{route}.php").read_text()
    for verb, path in re.findall(
        r"""Route::(get|post|patch|put|delete)\(['"]([^'"]+)""", text
    ):
        for kind in ["categories", "departments"] if "{kind}" in path else [""]:
            declared.add((verb, canonical(path.replace("{kind}", kind))))
documented = {
    (v, canonical(p)) for p, row in spec["paths"].items() for v in row if v in verbs
}
assert documented == declared, documented ^ declared
assert len(declared) == 42
print(f"Matched {len(declared)} HTTP methods and paths. Response contracts require separate tests.")

for file in [root / "README.md", *(root / "docs").glob("*.md")]:
    for link in re.findall(r"\]\(([^)]+)\)", file.read_text()):
        if not link.startswith(("http", "#")):
            target = file.parent / link.split("#")[0]
            assert target.exists(), (file.name, link)

for name in ["Illustrated-Guide", "Technical-Guide", "Presentation", "Project-Report"]:
    with fitz.open(root / f"docs/submission/CampusCare-{name}.pdf") as doc:
        for page in doc:
            text = page.get_text()
            assert text.strip() and not re.search("[\u4e00-\u9fff]", text)
            assert all(
                page.rect.contains(fitz.Rect(*b[:4])) for b in page.get_text("blocks")
            )
        if name in ("Technical-Guide", "Illustrated-Guide"):
            assert len(doc) == (21 if name == "Technical-Guide" else 4)
            for i, label in enumerate(
                (
                    "Report a fault",
                    "Assign the repair",
                    "Start and resolve",
                    "Rate the result",
                )
            ):
                page = doc[len(doc) - 4 + i]
                assert label in page.get_text() and page.get_images()
        print(name, len(doc), "pages checked")
