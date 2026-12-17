#!/usr/bin/env python3
"""
merge_result_root.py - rebuilds app/Filament/Resources/ResultRootResource.php from YOUR committed version
(keeping Term, Academic Session, the numeric cleaning, everything you added) and applies only the three
changes the update needs:

  1. permission control for the resource          (trait + $permissionGroup)
  2. "View Results" button respects permission    (->visible(...))
  3. "Generate CSV Template" -> "Download Template" with class picker, student names, Excel/CSV

Run from your project folder:   python merge_result_root.py --base bee0b99
Nothing else in your project is touched. The old downloadCsvTemplate() method is left in place (unused, harmless).
"""
import argparse, re, subprocess, sys

PATH = "app/Filament/Resources/ResultRootResource.php"

NEW_ACTION = """Tables\\Actions\\Action::make('download_template')
                    ->label('Download Template')
                    ->icon('heroicon-s-arrow-down-tray')
                    ->color('success')
                    ->button()
                    ->visible(fn () => \\App\\Filament\\Actions\\ResultTemplateDownload::allowed())
                    ->modalHeading(fn (ResultRoot $record) => 'Template for ' . $record->name)
                    ->modalSubmitActionLabel('Download')
                    ->form(fn (ResultRoot $record) => \\App\\Filament\\Actions\\ResultTemplateDownload::form($record))
                    ->action(fn (array $data, ResultRoot $record) => \\App\\Filament\\Actions\\ResultTemplateDownload::handle($data, $record)),"""


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True, help="commit with YOUR version (the one live before the update)")
    ap.add_argument("--file", default=PATH)
    ap.add_argument("--from-file", help="(testing) read the source from a file instead of git")
    a = ap.parse_args()

    if a.from_file:
        raw = open(a.from_file, "rb").read()
    else:
        r = subprocess.run(["git", "show", f"{a.base}:{a.file}"], capture_output=True)
        if r.returncode:
            sys.exit("git could not read your old version: " + r.stderr.decode(errors="ignore"))
        raw = r.stdout
    crlf = b"\r\n" in raw
    src = raw.decode("utf-8").replace("\r\n", "\n")

    if "download_template" in src and "AuthorizesByPermission" in src:
        sys.exit("This file already has the changes. Nothing to do.")

    problems = []

    # 1. trait + permission group
    src, n = re.subn(r"(class ResultRootResource extends Resource\s*\n\{\n)",
                     r"\1    use \\App\\Filament\\Concerns\\AuthorizesByPermission;\n\n    protected static string $permissionGroup = 'result_roots';\n\n", src, count=1)
    if not n: problems.append("could not find 'class ResultRootResource extends Resource {'")

    # 2. View Results visibility
    src, n = re.subn(r"(->label\('View Results'\)\s*\n)(\s*)(->url\()",
                     r"\1\2->visible(fn () => auth()->user()?->hasPermission('report_cards.view'))\n\2\3", src, count=1)
    if not n: problems.append("could not find the 'View Results' action")

    # 3. CSV template action -> new template action
    src, n = re.subn(r"Tables\\Actions\\Action::make\('CSV template'\).*?static::downloadCsvTemplate\(\$record\)\),",
                     lambda m: NEW_ACTION, src, count=1, flags=re.S)
    if not n: problems.append("could not find the 'CSV template' action")

    if problems:
        sys.exit("NOT WRITTEN. " + "; ".join(problems) + "\nSend me this file and I will adjust the script.")

    out = src.replace("\n", "\r\n") if crlf else src
    if a.from_file:
        print(out)
    else:
        open(a.file, "wb").write(out.encode("utf-8"))
        print(f"Wrote {a.file} (your version + 3 changes). Review with: git diff {a.base} -- {a.file}")


if __name__ == "__main__":
    main()
