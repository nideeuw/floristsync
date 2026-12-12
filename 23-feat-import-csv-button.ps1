# Tombol Import CSV (Justin)
# Buka terminal PowerShell di folder utama proyek, lalu paste seluruh isi file ini.
$utf8 = New-Object System.Text.UTF8Encoding($false)
function Write-File($Path, $Content) {
    $full = Join-Path (Get-Location) $Path
    New-Item -ItemType Directory -Force -Path (Split-Path $full) | Out-Null
    $text = $Content.Replace("`r`n", "`n") + "`n"
    [System.IO.File]::WriteAllText($full, $text, $utf8)
    Write-Host "Written: $Path"
}
function Edit-Text($Path, $Old, $New, $Label) {
    $full = Join-Path (Get-Location) $Path
    $raw = [System.IO.File]::ReadAllText($full)
    $crlf = $raw.Contains("`r`n")
    $c = $raw.Replace("`r`n", "`n")
    $Old = $Old.Replace("`r`n", "`n")
    $New = $New.Replace("`r`n", "`n")
    if ($c.Contains($New)) { Write-Host "Already done: $Label"; return }
    if (-not $c.Contains($Old)) { Write-Host "NOT FOUND (skipped): $Label"; return }
    $c = $c.Replace($Old, $New)
    if ($crlf) { $c = $c.Replace("`n", "`r`n") }
    [System.IO.File]::WriteAllText($full, $c, $utf8)
    Write-Host "Patched: $Label"
}

# resources/views/admin/products/index.blade.php
Edit-Text 'resources/views/admin/products/index.blade.php' '        <a href="{{ route(''admin.products.create'') }}" class="btn-primary">+ New Product</a>' @'
        <a href="{{ route('admin.products.import') }}" class="btn-outline" data-testid="product-import-open">Import CSV</a>
        <a href="{{ route('admin.products.create') }}" class="btn-primary">+ New Product</a>
'@ 'index.blade.php (1/1)'

# selenium-tests/tests/admin_inventory/test_ai_import.py
Edit-Text 'selenium-tests/tests/admin_inventory/test_ai_import.py' @'
    wait_source_text(driver, "Missing required column(s)")

'@ @'
    wait_source_text(driver, "Missing required column(s)")


@pytest.mark.tc("AT-AI-033")
def test_import_page_opens_from_the_product_list(as_role):
    driver = as_role("admin_inventory")
    open_page(driver, "/admin/products")
    submit(driver, by_testid("product-import-open"))
    assert path_of(driver) == "/admin/products/import"
    find(driver, by_testid("import-submit"))

'@ 'test_ai_import.py (1/1)'

# selenium-tests/make_test_cases.py
Edit-Text 'selenium-tests/make_test_cases.py' 'case("AT-AI-040", "SC-AI-05", "Admin inventory membuka halaman role lain", "Login admin inventory",' @'
case("AT-AI-033", "SC-AI-04", "Tombol Import CSV di daftar produk", "Login admin inventory",
     "Buka Product Catalog, klik Import CSV", "-", "Halaman import terbuka")
case("AT-AI-040", "SC-AI-05", "Admin inventory membuka halaman role lain", "Login admin inventory",
'@ 'make_test_cases.py (1/1)'

# Cek hasil: panjang isi dan jumlah karakter khusus tiap file harus sama dengan versi yang sudah diuji
$expected = @{
    'resources/views/admin/products/index.blade.php' = '4333:0'
    'selenium-tests/tests/admin_inventory/test_ai_import.py' = '3009:0'
    'selenium-tests/make_test_cases.py' = '29015:2'
}
function Get-Mark($Path) { if (-not (Test-Path $Path)) { return '' }; $t = [System.IO.File]::ReadAllText((Join-Path (Get-Location) $Path)).Replace("`r`n", "`n"); "$($t.Length):$([regex]::Matches($t, '[^\x00-\x7F]').Count)" }
$wrong = @($expected.Keys | Where-Object { (Get-Mark $_) -ne $expected[$_] })
if ($wrong.Count -eq 0) { Write-Host "BERHASIL: 3 file sesuai. Lanjut ke langkah berikutnya." -ForegroundColor Green } else { Write-Host "STOP: jangan commit, kabari Nida. File yang belum sesuai:" -ForegroundColor Red; $wrong }
