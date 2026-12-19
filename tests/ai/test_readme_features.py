"""The README features catalogue must stay in step with the configuration.

The "what it does" column is written by hand and reviewed like any text; the
keys, their existence and the links are checked here so adding a module or an
optional key without documenting it fails CI.
"""

import re
import unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
SECTION_TITLE = "## Funkcje i ustawienia"
COLUMNS = 5
KEY = re.compile(r"`([A-Z][A-Z0-9_]{3,})`")


def read(path: str) -> str:
    return (ROOT / path).read_text(encoding="utf-8")


def catalogue() -> str:
    readme = read("README.md")
    if SECTION_TITLE not in readme:
        return ""
    return re.split(r"\n## ", readme.split(SECTION_TITLE, 1)[1], maxsplit=1)[0]


def table_rows() -> list[list[str]]:
    rows = []
    for line in catalogue().splitlines():
        if line.startswith("|") and not re.match(r"^\|[\s:|-]+\|$", line):
            rows.append([cell.strip() for cell in line.strip().strip("|").split("|")])
    return rows[1:]  # header


def known_keys() -> set[str]:
    sources = [
        read("deploy/env/production.env.example"),
        read("deploy/env/optional.keys"),
        read(".env.example"),
        read("scripts/backup/backup.sh"),
    ]
    sources += [p.read_text(encoding="utf-8") for p in (ROOT / "config").glob("*.php")]
    found: set[str] = set()
    for text in sources:
        found |= set(re.findall(r"env\('([A-Z][A-Z0-9_]+)'", text))
        found |= set(re.findall(r"^#?\s*([A-Z][A-Z0-9_]{3,})=", text, re.M))
        found |= set(re.findall(r"^([A-Z][A-Z0-9_]{3,})$", text, re.M))
        found |= set(re.findall(r"BACKUP_[A-Z_]+", text))
    return found


class ReadmeFeaturesTest(unittest.TestCase):
    def test_the_catalogue_section_exists_after_new_project_start(self) -> None:
        readme = read("README.md")
        self.assertIn(SECTION_TITLE, readme)
        self.assertLess(readme.index("## Start nowego projektu"), readme.index(SECTION_TITLE))
        self.assertLess(readme.index(SECTION_TITLE), readme.index("## Codzienna praca"))

    def test_every_row_has_the_same_five_columns_and_no_empty_cell(self) -> None:
        rows = table_rows()
        self.assertGreater(len(rows), 10)
        for row in rows:
            self.assertEqual(COLUMNS, len(row), row)
            self.assertTrue(all(cell for cell in row), row)

    def test_every_module_key_of_config_modules_is_in_the_table(self) -> None:
        keys = re.findall(r"env\('(MODULE_[A-Z_]+)'", read("config/modules.php"))
        self.assertGreaterEqual(len(keys), 7)
        section = catalogue()
        for key in keys:
            self.assertIn(f"`{key}`", section, f"{key} is missing from the README catalogue")

    def test_every_optional_deploy_key_is_in_the_table(self) -> None:
        keys = [
            line.strip()
            for line in read("deploy/env/optional.keys").splitlines()
            if line.strip() and not line.startswith("#")
        ]
        self.assertGreater(len(keys), 20)
        section = catalogue()
        for key in keys:
            self.assertIn(f"`{key}`", section, f"{key} is missing from the README catalogue")

    def test_the_table_names_no_key_that_the_project_does_not_define(self) -> None:
        defined = known_keys()
        unknown = sorted({key for key in KEY.findall(catalogue()) if key not in defined})
        self.assertEqual([], unknown, "keys in the README catalogue that no config, env file or script defines")

    def test_links_point_to_existing_files(self) -> None:
        for row in table_rows():
            for target in re.findall(r"\]\(([^)#\s]+)(?:#[^)]*)?\)", row[-1]):
                if target.startswith("http"):
                    continue
                self.assertTrue((ROOT / target).exists(), f"{target} does not exist")

    def test_unknown_values_are_marked_not_guessed(self) -> None:
        # A cell may say "do ustalenia"; it must never contain a placeholder.
        for row in table_rows():
            for cell in row:
                self.assertNotRegex(cell, r"(?i)\b(tbd|todo|xxx|lorem)\b", row)


if __name__ == "__main__":
    unittest.main()
