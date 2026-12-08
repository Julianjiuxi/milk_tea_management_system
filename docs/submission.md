# Final course submission · 8 December 2026

The two hand-in files are **COMP3013 26F Group11 Report.pdf** and **COMP3013 26F Group11 Database.sql**. The report includes the finalized ER diagrams and `COMP3013_26F_Group11_Source.zip` as a PDF attachment, so the source webpages/backend are also delivered. Use the PDF reader's Attachments panel; a browser PDF viewer may hide it.

- Public repository: <https://github.com/Julianjiuxi/milk_tea_management_system>
- Fixed source revision: [course-submission-20261208-r2](https://github.com/Julianjiuxi/milk_tea_management_system/tree/course-submission-20261208-r2)
- [Fixed source ZIP](https://github.com/Julianjiuxi/milk_tea_management_system/archive/refs/tags/course-submission-20261208-r2.zip)
- [Report manuscript](report/final-report.md), [PDF builder](report/build_report.py), [final ER](report/assets/final-er.pdf)
- [Fresh SQL import evidence](evidence/submission-import-20261208.json), [validation manifest](submission-manifest.json)

The report and complete SQL are handed in directly. The full database and local credentials are not committed to the public repository. The tag identifies source code, not an online hosted demo. The PDF-embedded ZIP and GitHub ZIP represent the same revision but can have different ZIP byte hashes.

## Import the untouched historical dataset

Validated with PHP 8.2.12 and MariaDB 10.4.32 in XAMPP. Start MariaDB first. From the extracted repository root, in PowerShell:

```powershell
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '3306'
$env:DB_USER = 'root'
# Set DB_PASS to your local database password if required.
$env:DB_NAME = 'milk_tea_sim_course_review'
New-Item -ItemType Directory -Path tmp -Force | Out-Null
Copy-Item docs/submission-manifest.json tmp/review-manifest.json
& 'D:\xampp\php\php.exe' sim/verify.php `
  --database=milk_tea_sim_course_review `
  --report=tmp/review-manifest.json `
  '--import=D:/submission/COMP3013 26F Group11 Database.sql'
```

Adjust the XAMPP path and the SQL file path. The target must be new and contain `_sim`; existing databases are never cleared by this verifier. It creates the target and validates the file hash before importing. The SQL contains no CREATE DATABASE or USE statement; manual phpMyAdmin import into a selected, empty utf8mb4 database is also possible. Its size can exceed phpMyAdmin's upload limit, so the native-client verifier is preferred.

Expected baseline: **17 tables, 583,552 rows; all 16 consistency checks and all 17 table fingerprints pass**. Order dates span 2026-01-01 through 2026-03-18. The export is 35,359,410 bytes, SHA-256:

```text
bb09930b7dabce2f2c0da4a3452d7502ce1a873664aa55a809b74af30f42e7ee
```

Do not initialize menus over this historical dataset. Run tests that rebuild fixtures only on their explicitly named `_test` databases. Verify the baseline before adding an account or exercising writes.

## Create a review administrator without changing existing accounts

After the baseline check, use the imported `_review` database as a writable copy:

```powershell
$env:DB_NAME = 'milk_tea_sim_course_review'
$reviewSecret = Read-Host 'Choose a reviewer password' -AsSecureString
$env:APP_REVIEW_PASSWORD = [System.Net.NetworkCredential]::new('', $reviewSecret).Password
try {
    & 'D:\xampp\php\php.exe' backend/scripts/create_review_admin.php
} finally {
    Remove-Item Env:APP_REVIEW_PASSWORD -ErrorAction SilentlyContinue
    $reviewSecret.Dispose()
}
```

The login is `course_reviewer`; use the password you chose. This CLI-only helper requires a database name ending in `_review`, an existing store (default 1), and a new login. It adds one administrator, never replaces an existing password, and prints no secret. Options: `--store-id=1`, `--login=course_reviewer`, `--name=Course Reviewer`. After adding the employee, the working copy intentionally no longer matches all baseline fingerprints. Keep the original SQL unchanged.

Synthetic customer passwords are `00000000`; alternatively register a new customer in the writable copy. The system does not depend on knowledge of the author's administrator password.

## Launch and inspect

```powershell
$env:APP_READ_ONLY = '0'
& 'D:\xampp\php\php.exe' -S 127.0.0.1:8000 -t . backend/router.php
```

Open <http://127.0.0.1:8000/frontend/index.html>. Use separate browsers or a private window for customer and administrator sessions. For history charts, apply dates **2026-01-01 to 2026-03-18**. A full-year graph includes days outside the actual simulated period.

The PHP built-in server is a convenient review path. The course demonstration used [XAMPP Apache dual-site deployment](apache-deployment.md): writable base on 8080 and read-only history on 8081. Follow the checked-in `deploy/apache` templates for the actual installation path and database names. Do not point both sites to the same database unintentionally.

## Report build

Python dependencies: `reportlab`, `pypdf`. The default font directory is `C:/Windows/Fonts` (Times New Roman and Microsoft YaHei); pass `--font-dir` for another directory containing those font files. The builder does not read database credentials. From the root:

```powershell
git archive --format=zip --prefix=Coffeeciaga/ `
  --output=tmp/source.zip course-submission-20261208-r2
$reportCommit = git rev-parse course-submission-20261208-r2
python docs/report/build_report.py --commit $reportCommit `
  --source-zip tmp/source.zip --output tmp/Report.pdf
```

The PDF combines the manuscript, release checksum page and four vector ER pages, and embeds the exact `source.zip`. The final submitted PDF was rendered and visually inspected; source archives exclude runtime data and credentials.

## Scope of the normalization claim

The project deliberately retains the finalized 17 physical tables. [The formal analysis](BCNF-rec.md) supplies BCNF logical decompositions and explicitly discloses physical redundancy; it does not claim that documentation alone makes every deployed table 3NF/BCNF. An actual normalized migration is outside this frozen submission.
