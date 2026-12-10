"""Enforce the runtime-neutral root and independent Composer boundaries."""
import json
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]


def read_json(name):
    return json.loads((ROOT / name).read_text(encoding="utf-8"))


def main():
    for legacy in ("composer.json", "src", "config", "tests", "services", "examples"):
        assert not (ROOT / legacy).exists(), f"runtime code is still at the root: {legacy}"
    for module in ("php", "laravel", "node", "go", "ruby", "rust", "conformance"):
        assert (ROOT / "sdk" / module).is_dir(), f"missing SDK: {module}"
    for module in ("php", "laravel", "node", "go", "ruby", "rust"):
        for part in ("examples", "tests"):
            folder = ROOT / "sdk" / module / part
            assert folder.is_dir() and any(p.is_file() for p in folder.rglob("*")), f"{module}/{part} is missing"
    php = read_json("sdk/php/composer.json")
    laravel = read_json("sdk/laravel/composer.json")
    assert php["name"] == "kefyusuf/netopenx-php"
    assert "laravel" not in php.get("extra", {})
    assert not any(req.startswith(("illuminate/", "laravel/")) for req in php["require"])
    assert laravel["require"][php["name"]] == php["version"]
    assert laravel["extra"]["laravel"]["providers"] == ["Kefyusuf\\NetOpenX\\Laravel\\NetOpenXServiceProvider"]
    assert not (ROOT / "sdk/php/src/Laravel").exists()
    assert (ROOT / "sdk/php/services/gateway/router.php").is_file()
    assert (ROOT / "sdk/node/examples/dealer-panel/server.mjs").is_file()
    for file in (ROOT / "docs").rglob("*"):
        if file.is_file():
            assert file.suffix == ".md", f"unexpected runtime source in docs: {file.relative_to(ROOT)}"
    print("PASS runtime-neutral root and isolated PHP/Laravel SDKs")


if __name__ == "__main__":
    main()
