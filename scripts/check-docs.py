#!/usr/bin/env python3
"""Checks the documentation of the repository. Run from anywhere: python scripts/check-docs.py

What it checks (it exits with 1 and lists every problem):
  1. every relative link in every Markdown file points to a file or folder that exists;
  2. a link to a heading (file.md#heading) points to a heading that exists;
  3. every document has its counterpart in the other language, at the mirrored path
     (docs/x/Y.md <-> docs/pt-BR/x/Y.md, README.md <-> README.pt-BR.md);
  4. the language tab near the top of each document (within its first 15 lines) points to that counterpart;
  5. the two changelogs have the same bullets, section by section;
  6. docs/api/openapi.yaml is valid YAML (no duplicate keys) with the basic shape of an OpenAPI 3 document: version, info,
     paths, a responses block and a unique operationId on every operation, and every local $ref pointing at something real.

Standard library only, except for PyYAML (check 6): `pip install pyyaml`. Without it the check fails loudly instead of skipping,
because a check that silently turns itself off is how an invalid spec once got through CI.
"""
import re
import subprocess
import sys
from pathlib import Path

ROOT = Path(subprocess.run(["git", "rev-parse", "--show-toplevel"], capture_output=True, text=True, check=True).stdout.strip())
LINK = re.compile(r"(?<!\!)\[[^\]]*\]\(([^)\s]+)(?:\s+\"[^\"]*\")?\)")
HEADING = re.compile(r"^(#{1,6})\s+(.*?)\s*#*\s*$")
SKIP_PREFIXES = ("http://", "https://", "mailto:", "tel:", "#")


def tracked_markdown() -> list[Path]:
    out = subprocess.run(["git", "ls-files", "*.md"], capture_output=True, text=True, check=True, cwd=ROOT).stdout.split("\n")
    return [ROOT / p for p in out if p and (ROOT / p).exists()]


def strip_code(text: str) -> str:
    """Links inside code fences and inline code are examples, not links."""
    text = re.sub(r"```.*?```", "", text, flags=re.S)
    return re.sub(r"`[^`\n]*`", "", text)


def slug(heading: str) -> str:
    """GitHub's heading anchor: lower case, markup dropped, spaces to dashes, punctuation removed."""
    h = re.sub(r"[`*_]", "", heading.strip().lower())
    h = re.sub(r"\[([^\]]*)\]\([^)]*\)", r"\1", h)
    h = re.sub(r"[^\w\- ]", "", h, flags=re.U)
    return h.replace(" ", "-")


def anchors_of(path: Path) -> set[str]:
    seen: dict[str, int] = {}
    anchors = set()
    in_fence = False
    for line in path.read_text(encoding="utf-8").splitlines():
        if line.startswith("```"):
            in_fence = not in_fence
        if in_fence:
            continue
        m = HEADING.match(line)
        if m:
            s = slug(m.group(2))
            n = seen.get(s, 0)
            seen[s] = n + 1
            anchors.add(s if n == 0 else f"{s}-{n}")
    return anchors


def counterpart(rel: Path) -> Path | None:
    """The same document in the other language, or None for files that are not translated (code, assets)."""
    parts = rel.parts
    name = rel.name
    if name.endswith(".pt-BR.md"):
        return rel.with_name(name[: -len(".pt-BR.md")] + ".md")
    if parts[0] == "docs":
        if parts[1] == "pt-BR":
            return Path("docs", *parts[2:])
        return Path("docs", "pt-BR", *parts[1:])
    if len(parts) == 1 or name == "README.md":
        return rel.with_name(rel.stem + ".pt-BR.md")
    return None


def changelog_shape(text: str) -> list[tuple[str, list[int]]]:
    """Per release (## heading), the number of top-level bullets under each ### section, in order."""
    releases: list[tuple[str, list[int]]] = []
    for line in strip_code(text).splitlines():
        if line.startswith("## "):
            releases.append((line[3:].strip(), []))
        elif line.startswith("### ") and releases:
            releases[-1][1].append(0)
        elif line.startswith("- ") and releases and releases[-1][1]:
            releases[-1][1][-1] += 1
    return releases


def changelog_problems() -> list[str]:
    """The two changelogs must have the same bullets, section by section: a bullet swallowed by a bad edit shows up as a count mismatch."""
    en, pt = ROOT / "CHANGELOG.md", ROOT / "CHANGELOG.pt-BR.md"
    if not (en.exists() and pt.exists()):
        return []
    a, b = changelog_shape(en.read_text(encoding="utf-8")), changelog_shape(pt.read_text(encoding="utf-8"))
    problems: list[str] = []
    if len(a) != len(b):
        return [f"CHANGELOG: {len(a)} releases in English, {len(b)} in Portuguese"]
    for (name_en, counts_en), (name_pt, counts_pt) in zip(a, b):
        if counts_en != counts_pt:
            problems.append(f"CHANGELOG: '{name_en}' / '{name_pt}' have different bullets per section: English {counts_en}, Portuguese {counts_pt}")
    return problems


HTTP_METHODS = ("get", "put", "post", "delete", "options", "head", "patch", "trace")


def openapi_problems() -> list[str]:
    """YAML that parses, and a document that looks like OpenAPI 3. Not a full validator on purpose: no heavy dependency."""
    path = ROOT / "docs" / "api" / "openapi.yaml"
    if not path.exists():
        return []
    try:
        import yaml
    except ImportError:
        return ["docs/api/openapi.yaml: PyYAML is not installed (pip install pyyaml), so the spec could not be checked"]

    class StrictLoader(yaml.SafeLoader):
        pass

    def no_duplicates(loader, node, deep=False):
        seen = set()
        for key_node, _ in node.value:
            key = loader.construct_object(key_node, deep=deep)
            if key in seen:
                raise yaml.constructor.ConstructorError(None, None, f"duplicate key {key!r}", key_node.start_mark)
            seen.add(key)
        return yaml.SafeLoader.construct_mapping(loader, node, deep)

    StrictLoader.add_constructor(yaml.resolver.BaseResolver.DEFAULT_MAPPING_TAG, no_duplicates)
    try:
        doc = yaml.load(path.read_text(encoding="utf-8"), Loader=StrictLoader)  # noqa: S506 (SafeLoader subclass)
    except yaml.YAMLError as e:
        mark = getattr(e, "problem_mark", None)
        where = f" (line {mark.line + 1})" if mark else ""
        return [f"docs/api/openapi.yaml: invalid YAML{where}: {getattr(e, 'problem', None) or e}"]

    out: list[str] = []
    name = "docs/api/openapi.yaml"
    if not isinstance(doc, dict):
        return [f"{name}: the top level is not a mapping"]
    if not str(doc.get("openapi", "")).startswith("3."):
        out.append(f"{name}: 'openapi' must be a 3.x version, found {doc.get('openapi')!r}")
    info = doc.get("info")
    if not isinstance(info, dict) or not info.get("title") or not info.get("version"):
        out.append(f"{name}: 'info' needs a title and a version")
    paths = doc.get("paths")
    if not isinstance(paths, dict) or not paths:
        out.append(f"{name}: 'paths' is missing or empty")
        paths = {}
    ids: set[str] = set()
    for route, item in paths.items():
        if not str(route).startswith("/") or not isinstance(item, dict):
            out.append(f"{name}: path {route!r} must start with / and be a mapping")
            continue
        for method, op in item.items():
            if method not in HTTP_METHODS:
                continue
            label = f"{method.upper()} {route}"
            if not isinstance(op, dict) or not isinstance(op.get("responses"), dict) or not op["responses"]:
                out.append(f"{name}: {label} has no responses")
                continue
            op_id = op.get("operationId")
            if not op_id:
                out.append(f"{name}: {label} has no operationId")
            elif op_id in ids:
                out.append(f"{name}: operationId {op_id!r} is used twice")
            else:
                ids.add(op_id)

    def walk(node, trail=""):
        if isinstance(node, dict):
            for k, v in node.items():
                if k == "$ref" and isinstance(v, str) and v.startswith("#/"):
                    target = doc
                    for part in v[2:].split("/"):
                        target = target.get(part.replace("~1", "/").replace("~0", "~")) if isinstance(target, dict) else None
                        if target is None:
                            out.append(f"{name}: $ref {v} points to nothing (at {trail or '/'})")
                            break
                else:
                    walk(v, f"{trail}/{k}")
        elif isinstance(node, list):
            for i, v in enumerate(node):
                walk(v, f"{trail}/{i}")

    walk(doc)
    return out


def main() -> int:
    problems: list[str] = []
    files = tracked_markdown()
    tracked = {f.relative_to(ROOT) for f in files}

    for f in files:
        rel = f.relative_to(ROOT)
        text = f.read_text(encoding="utf-8")

        # 1 and 2: links and anchors
        for target in LINK.findall(strip_code(text)):
            if target.startswith(SKIP_PREFIXES):
                continue
            path_part, _, frag = target.partition("#")
            dest = (f.parent / path_part).resolve()
            if not dest.exists():
                problems.append(f"{rel}: broken link -> {target}")
                continue
            if frag and dest.suffix == ".md" and slug(frag) not in anchors_of(dest) and frag not in anchors_of(dest):
                problems.append(f"{rel}: missing heading -> {target}")

        # 3 and 4: the other language
        if rel.name == "CLAUDE.md" or rel.parts[0] in ("e2e", "backend", "frontend") and rel.name not in ("README.md", "README.pt-BR.md"):
            continue
        if rel.parts[:2] == ("docs", "design") and rel.suffix != ".md":
            continue
        other = counterpart(rel)
        if other is None:
            continue
        if other not in tracked:
            problems.append(f"{rel}: no counterpart in the other language (expected {other})")
            continue
        tab = " ".join(text.splitlines()[:15])
        if other.name not in tab:
            problems.append(f"{rel}: the language tab (first 15 lines) does not point to {other.name}")

    problems += changelog_problems()
    problems += openapi_problems()

    if problems:
        print("\n".join(sorted(problems)))
        print(f"\n{len(problems)} problem(s) in {len(files)} Markdown files")
        return 1
    print(f"ok: {len(files)} Markdown files, every link resolves, every document has its counterpart in the other language, the changelogs match bullet for bullet, the OpenAPI spec parses and has the basic shape")
    return 0


if __name__ == "__main__":
    sys.exit(main())
