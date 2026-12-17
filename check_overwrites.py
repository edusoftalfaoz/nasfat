#!/usr/bin/env python3
"""
check_overwrites.py - find files the School Portal update changed that it should NOT have,
and files you had customised that it overwrote.  Uses your git history, so it is exact.

Run inside your project (a git repo), giving the commit that was live BEFORE the update:

    python check_overwrites.py --base bee0b99            # report only (changes nothing)
    python check_overwrites.py --base bee0b99 --restore  # put back the files that should never have changed
"""
import argparse, hashlib, json, subprocess, sys

PAYLOAD = json.loads(r'''{"orig": {"app/Filament/Pages/BatchAttendance.php": "72e1b6367fc644b1", "app/Filament/Resources/AttendanceResource.php": "59358869128ff2cb", "app/Filament/Resources/AuditLogResource.php": "d78c19cbcebc30df", "app/Filament/Resources/BookResource.php": "7cdec25ffe638524", "app/Filament/Resources/BranchResource.php": "7efeb2ed9b4feec0", "app/Filament/Resources/BusResource.php": "0eb3f14b494a43b4", "app/Filament/Resources/CommunicationResource.php": "a36c41e2cad01198", "app/Filament/Resources/ExamResource.php": "e79536d16e162e98", "app/Filament/Resources/GradingSystemResource.php": "4a3538cff3b43594", "app/Filament/Resources/HomeworkResource.php": "c78d300b64e2ac2a", "app/Filament/Resources/HostelResource.php": "4b4bc3a21866ca15", "app/Filament/Resources/InventoryResource.php": "1ce9767d68b11319", "app/Filament/Resources/NoticeResource.php": "519ecad0eefe99e5", "app/Filament/Resources/NoticeboardResource.php": "6207d0d3e3e2ff8d", "app/Filament/Resources/ResultRootResource.php": "23967a30008a2390", "app/Filament/Resources/ResultUploadResource.php": "bde57913bb74b2de", "app/Filament/Resources/ResultUploadResource/Pages/CreateResultUpload.php": "254c5b3af21ebd64", "app/Filament/Resources/ResultUploadResource/Pages/EditResultUpload.php": "df0f514eb82522d3", "app/Filament/Resources/ResultUploadResource/Pages/ListResultUploads.php": "d695157f260901e5", "app/Filament/Resources/SchoolClassResource.php": "bd6823036aee75bb", "app/Filament/Resources/SectionResource.php": "7bed6957d89e6651", "app/Filament/Resources/SettingResource.php": "30c8fbd54962be3e", "app/Filament/Resources/SkillBehaviourResource.php": "402ce38abf2aebed", "app/Filament/Resources/StudentResource.php": "0d64d61406060096", "app/Filament/Resources/StudentiResource.php": "2cb24816e00c16c7", "app/Filament/Resources/SubjectResource.php": "04e6f9198352a031", "app/Filament/Resources/TeacherResource.php": "a1899d5820bacd79", "app/Filament/Resources/TeacherResource/Pages/CreateTeacher.php": "0b4b9332dbcc805e", "app/Filament/Resources/TeacherResource/Pages/EditTeacher.php": "8df4b136cda0dcc7", "app/Filament/Resources/TimetableResource.php": "c93262a9866605ef", "app/Http/Controllers/HomeworkController.php": "20f8ddb823529db1", "app/Http/Controllers/ResultController.php": "b248b2688fb0ecd8", "app/Models/Permission.php": "36da5046006dfa00", "app/Models/ResultUpload.php": "dbe0cee02505e5a9", "app/Models/Role.php": "4e6f2de9b8c7a6ce", "app/Models/User.php": "e445a99d68d85c48", "app/Providers/AppServiceProvider.php": "caf306ef6a25a547", "app/Services/ResultService.php": "0f098846909c5e67", "bootstrap/app.php": "bba9ff06394e0df3", "composer.json": "3ebf32167a148fa0", "composer.lock": "fbcce92432908297", "config/services.php": "2226be3fa0e560fc", "database/seeders/DatabaseSeeder.php": "03b392bf45ef0e52", "resources/views/filament/resources/result-upload-resource/pages/manual-entry.blade.php": "20bd09dbb5dd4109", "resources/views/tables/columns/branches.blade.php": "4623f93bbf7ed327", "resources/views/tables/columns/classes.blade.php": "0c74caf3e4e81eff", "resources/views/tables/columns/subject.blade.php": "5b19081dd0790674", "routes/web.php": "9cfc0883874de905", "app/Filament/Pages/ManualEntryPage.php": "617c44d08d26c47e", "app/Filament/Resources/FeeResource.php": "d615eb7baf6cf976", "app/Filament/Resources/FeeResource/Pages/CreateFee.php": "9badf74878bcab7d", "app/Filament/Resources/FeeResource/Pages/EditFee.php": "043a74ff696b2635", "app/Filament/Resources/FeeResource/Pages/ListFees.php": "8e4e7c48791a3ed1", "app/Http/Controllers/ResultUploadController.php": "b1c1a36f428582f4", "app/Models/Fee.php": "34184676cb692484", "app/Models/FeeInvoice.php": "39bcc5380e939a8c", "database/database.sqlite": "11c463c407b21b70", "resources/views/filament/pages/manual-entry-page.blade.php": "16ecc4d794c408e6"}, "added": [".env.example", ".gitignore", "README.md", "app/Console/Commands/CreateAdmin.php", "app/Console/Commands/SyncPermissions.php", "app/Filament/Actions/FeeActions.php", "app/Filament/Actions/ResultTemplateDownload.php", "app/Filament/Concerns/AuthorizesByPermission.php", "app/Filament/Concerns/HandlesPermissionPicker.php", "app/Filament/Resources/FeePaymentResource.php", "app/Filament/Resources/FeePaymentResource/Pages/ListFeePayments.php", "app/Filament/Resources/FeeStructureResource.php", "app/Filament/Resources/FeeStructureResource/Pages/CreateFeeStructure.php", "app/Filament/Resources/FeeStructureResource/Pages/EditFeeStructure.php", "app/Filament/Resources/FeeStructureResource/Pages/ListFeeStructures.php", "app/Filament/Resources/ResultUploadResource/Pages/ManualEntry.php", "app/Filament/Resources/RoleResource.php", "app/Filament/Resources/RoleResource/Pages/CreateRole.php", "app/Filament/Resources/RoleResource/Pages/EditRole.php", "app/Filament/Resources/RoleResource/Pages/ListRoles.php", "app/Filament/Resources/StudentFeeResource.php", "app/Filament/Resources/StudentFeeResource/Pages/CreateStudentFee.php", "app/Filament/Resources/StudentFeeResource/Pages/ListStudentFees.php", "app/Filament/Resources/StudentFeeResource/Pages/ViewStudentFee.php", "app/Filament/Resources/StudentFeeResource/RelationManagers/PaymentsRelationManager.php", "app/Filament/Student/Resources/MyFeeResource.php", "app/Filament/Student/Resources/MyFeeResource/Pages/ListMyFees.php", "app/Filament/Student/Resources/MyFeeResource/Pages/ViewMyFee.php", "app/Filament/Student/Resources/MyFeeResource/RelationManagers/PaymentsRelationManager.php", "app/Filament/Support/PermissionPicker.php", "app/Filament/Widgets/FeeStatsOverview.php", "app/Http/Controllers/FeeReceiptController.php", "app/Http/Controllers/PaystackCallbackController.php", "app/Http/Controllers/PaystackWebhookController.php", "app/Http/Middleware/EnsureHasPermission.php", "app/Models/FeePayment.php", "app/Models/FeeStructure.php", "app/Models/FeeStructureItem.php", "app/Models/StudentFee.php", "app/Models/StudentFeeItem.php", "app/Notifications/PaymentReceived.php", "app/Services/FeeException.php", "app/Services/FeeService.php", "app/Services/PaystackException.php", "app/Services/PaystackService.php", "app/Support/FeeExport.php", "app/Support/Money.php", "app/Support/PermissionRegistry.php", "app/Support/Results/ClassRoster.php", "app/Support/Results/ResultCalculator.php", "app/Support/Results/ResultImportException.php", "app/Support/Results/ResultImporter.php", "app/Support/Results/ResultTemplate.php", "app/Support/Results/SpreadsheetReader.php", "artisan", "config/permissions.php", "database/migrations/2026_12_13_000001_upgrade_roles_and_permissions.php", "database/migrations/2026_12_13_000100_create_fee_management_tables.php", "phpunit.xml", "resources/views/fees/receipt.blade.php", "tests/Feature/FeeTest.php", "tests/Feature/PanelSmokeTest.php", "tests/Feature/PermissionsTest.php", "tests/Feature/ReportCardCompatibilityTest.php", "tests/Feature/ResultImportTest.php", "tests/Feature/UiFlowsTest.php", "tests/Support/SchoolFixtures.php", "tests/TestCase.php"], "deleted": ["app/Filament/Pages/ManualEntryPage.php", "app/Filament/Resources/FeeResource.php", "app/Filament/Resources/FeeResource/Pages/CreateFee.php", "app/Filament/Resources/FeeResource/Pages/EditFee.php", "app/Filament/Resources/FeeResource/Pages/ListFees.php", "app/Http/Controllers/ResultUploadController.php", "app/Models/Fee.php", "app/Models/FeeInvoice.php", "database/database.sqlite", "resources/views/filament/pages/manual-entry-page.blade.php"]}''')
ORIG = PAYLOAD["orig"]          # fingerprint of the Al-Ihsan version of each file the update changes
ADDED = set(PAYLOAD["added"])   # files the update creates
DELETED = set(PAYLOAD["deleted"])
INTENDED = set(ORIG) | ADDED | DELETED


def git(*a, check=True, raw=False):
    r = subprocess.run(["git", *a], capture_output=True, check=False)
    if check and r.returncode:
        sys.exit("git error: " + r.stderr.decode(errors="ignore").strip())
    return r.stdout if raw else r.stdout.decode(errors="ignore")


def fp(b: bytes) -> str:
    return hashlib.sha256(b.replace(b"\r\n", b"\n")).hexdigest()[:16]


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument("--base", required=True, help="commit that was live before the update (e.g. bee0b99)")
    ap.add_argument("--head", default="HEAD")
    ap.add_argument("--restore", action="store_true", help="git-checkout the unintended files back to --base")
    a = ap.parse_args()

    changed = [l.split("\t") for l in git("diff", "--name-status", a.base, a.head).splitlines() if l.strip()]
    unintended, customised, fine = [], [], 0

    for status, *paths in changed:
        path = paths[-1]
        if path.startswith(("tests/", "vendor/")) or path in (".vscode/settings.json",):
            continue
        if path not in INTENDED:
            # touched by the commit, but the update was not supposed to touch it
            existed_before = subprocess.run(["git", "cat-file", "-e", f"{a.base}:{path}"], capture_output=True).returncode == 0
            if existed_before:
                unintended.append((status, path))
            continue
        if path in ORIG:
            old = subprocess.run(["git", "show", f"{a.base}:{path}"], capture_output=True)
            if old.returncode == 0 and fp(old.stdout) != ORIG[path]:
                customised.append(path)   # your version was different from the Al-Ihsan one
                continue
        fine += 1

    print(f"\nChecked {len(changed)} changed files between {a.base} and {a.head}.\n")

    print(f"A) OVERWRITTEN BY MISTAKE - the update should never have touched these ({len(unintended)}):")
    for s, p in unintended:
        print(f"   [{s}] {p}")
    if not unintended:
        print("   none")

    print(f"\nB) YOUR CUSTOMISED FILES that the update replaced - need a manual merge ({len(customised)}):")
    for p in customised:
        print(f"   {p}      (see: git diff {a.base} {a.head} -- {p})")
    if not customised:
        print("   none")

    print(f"\nC) Changed exactly as intended: {fine}")

    if a.restore and unintended:
        print("\nRestoring group A from", a.base, "...")
        for s, p in unintended:
            git("checkout", a.base, "--", p)
            print("   restored", p)
        print("Done. Review with `git status`, then commit.")
    elif unintended:
        print("\nRe-run with --restore to put group A back (group B is never touched automatically).")


if __name__ == "__main__":
    main()
