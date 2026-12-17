import zipfile, pathlib, sys
BACKUP = r"C:\Users\USER\Desktop\Adeoti Digital Assets\school_portal_backup_20261214_082021.zip"
FILES = """
app/Helpers/SchoolHelper.php
app/Http/Controllers/HomeController.php
app/Providers/Filament/AdminPanelProvider.php
app/Providers/Filament/StudentPanelProvider.php
resources/views/fronts/edusoft-themes/elegant/home.blade.php
resources/views/fronts/edusoft-themes/elegant/includes/footer.blade.php
resources/views/fronts/edusoft-themes/elegant/includes/header.blade.php
resources/views/fronts/edusoft-themes/elegant/includes/hero.blade.php
resources/views/fronts/edusoft-themes/elegant/includes/page-sections.blade.php
resources/views/fronts/edusoft-themes/layouts/app.blade.php
""".split()
z = zipfile.ZipFile(BACKUP)
for f in FILES:
    if f in z.namelist():
        pathlib.Path(f).parent.mkdir(parents=True, exist_ok=True)
        pathlib.Path(f).write_bytes(z.read(f)); print("restored", f)
    else:
        print("NOT IN BACKUP (unchanged by the update):", f)