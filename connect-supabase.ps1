$ErrorActionPreference = 'Stop'

$projectRoot = $PSScriptRoot
$phpPath = 'C:\xampp\php\php.exe'
$migrationPath = Join-Path $projectRoot 'migrate-mysql-to-supabase.php'

if (-not (Test-Path -LiteralPath $phpPath)) {
    throw "Hindi makita ang PHP sa $phpPath. I-check ang XAMPP installation."
}

Write-Host 'Campus Finds - Supabase connection setup' -ForegroundColor Cyan
Write-Host 'Sa Supabase, pumunta sa Connect > Session pooler at kopyahin ang Host at User.'
Write-Host 'Huwag gamitin ang project URL bilang database host.'

$supabaseHost = Read-Host 'Supabase Session pooler host'
$supabaseUser = Read-Host 'Supabase database user'
if ([string]::IsNullOrWhiteSpace($supabaseHost) -or [string]::IsNullOrWhiteSpace($supabaseUser)) {
    throw 'Kailangan ang Supabase host at user.'
}

$securePassword = Read-Host 'Supabase database password' -AsSecureString
$passwordPointer = [Runtime.InteropServices.Marshal]::SecureStringToBSTR($securePassword)

try {
    $env:CAMPUS_FINDS_DB_DRIVER = 'pgsql'
    $env:CAMPUS_FINDS_DB_HOST = $supabaseHost.Trim()
    $env:CAMPUS_FINDS_DB_PORT = '5432'
    $env:CAMPUS_FINDS_DB_NAME = 'postgres'
    $env:CAMPUS_FINDS_DB_USER = $supabaseUser.Trim()
    $env:CAMPUS_FINDS_DB_SSLMODE = 'require'
    $env:CAMPUS_FINDS_DB_PASSWORD = [Runtime.InteropServices.Marshal]::PtrToStringBSTR($passwordPointer)

    Write-Host 'Naglilipat ng local XAMPP MySQL data sa Supabase...' -ForegroundColor Yellow
    & $phpPath -d extension=pdo_pgsql -d extension=pgsql $migrationPath
    if ($LASTEXITCODE -ne 0) {
        throw 'Hindi natapos ang database migration. Tingnan ang error sa itaas.'
    }

    Write-Host 'Tapos na ang migration. Binubuksan ang Campus Finds sa http://127.0.0.1:8000' -ForegroundColor Green
    & $phpPath `
        -d extension=pdo_pgsql `
        -d extension=pgsql `
        -d post_max_size=32M `
        -d memory_limit=128M `
        -S 127.0.0.1:8000 `
        -t $projectRoot
}
finally {
    Remove-Item Env:CAMPUS_FINDS_DB_DRIVER -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_HOST -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_PORT -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_NAME -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_USER -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_SSLMODE -ErrorAction SilentlyContinue
    Remove-Item Env:CAMPUS_FINDS_DB_PASSWORD -ErrorAction SilentlyContinue
    if ($passwordPointer -ne [IntPtr]::Zero) {
        [Runtime.InteropServices.Marshal]::ZeroFreeBSTR($passwordPointer)
    }
}
