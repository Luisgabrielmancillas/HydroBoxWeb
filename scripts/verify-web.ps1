[CmdletBinding()]
param(
    [string]$PhpPath = 'php',
    [string]$ComposerPath = 'composer',
    [string]$NpmPath = 'npm',
    [switch]$SkipInstall
)

$ErrorActionPreference = 'Stop'
Set-StrictMode -Version Latest

function Resolve-Executable {
    param(
        [Parameter(Mandatory)]
        [string]$Candidate
    )

    if (Test-Path -LiteralPath $Candidate -PathType Leaf) {
        return (Resolve-Path -LiteralPath $Candidate).Path
    }

    $command = Get-Command -Name $Candidate -ErrorAction SilentlyContinue
    if ($null -eq $command) {
        throw "No se encontró '$Candidate'. Indica la ruta mediante los parámetros del script."
    }

    return $command.Source
}

function Invoke-Checked {
    param(
        [Parameter(Mandatory)]
        [string]$Label,
        [Parameter(Mandatory)]
        [string]$Executable,
        [string[]]$Arguments = @()
    )

    Write-Host "==> $Label"
    & $Executable @Arguments
    if ($LASTEXITCODE -ne 0) {
        throw "$Label falló con exit code $LASTEXITCODE."
    }
}

$php = Resolve-Executable -Candidate $PhpPath
$composer = Resolve-Executable -Candidate $ComposerPath
$npm = Resolve-Executable -Candidate $NpmPath

function Invoke-Composer {
    param(
        [Parameter(Mandatory)]
        [string]$Label,
        [Parameter(Mandatory)]
        [string[]]$Arguments
    )

    if ([System.IO.Path]::GetExtension($composer) -eq '.phar') {
        Invoke-Checked -Label $Label -Executable $php -Arguments (@($composer) + $Arguments)
        return
    }

    Invoke-Checked -Label $Label -Executable $composer -Arguments $Arguments
}

Invoke-Composer -Label 'Validar composer.json' -Arguments @('validate', '--strict')
Invoke-Composer -Label 'Validar requisitos de composer.lock' -Arguments @('check-platform-reqs', '--lock')

if (-not $SkipInstall) {
    Invoke-Composer -Label 'Instalar composer.lock' -Arguments @(
        'install', '--no-interaction', '--prefer-dist', '--no-progress'
    )
}

$trackedPhp = @(& git ls-files -- '*.php')
if ($LASTEXITCODE -ne 0) {
    throw 'No se pudo obtener el inventario PHP versionado.'
}

foreach ($file in $trackedPhp) {
    $syntaxOutput = & $php -l $file 2>&1
    if ($LASTEXITCODE -ne 0) {
        $detail = $syntaxOutput -join [Environment]::NewLine
        throw "Sintaxis PHP inválida en ${file}:`n$detail"
    }
}
Write-Host "==> Sintaxis PHP: $($trackedPhp.Count) archivos válidos"

Invoke-Checked -Label 'Pest con SQLite en memoria' -Executable $php -Arguments @('vendor/bin/pest')

if (-not $SkipInstall) {
    Invoke-Checked -Label 'Instalar package-lock.json' -Executable $npm -Arguments @(
        'ci', '--no-audit', '--no-fund'
    )
}

Invoke-Checked -Label 'Auditar dependencias frontend' -Executable $npm -Arguments @('audit', '--package-lock-only', '--audit-level=high', '--omit=optional')
Invoke-Checked -Label 'Build Vite' -Executable $npm -Arguments @('run', 'build')
Invoke-Checked -Label 'Camera media boundary' -Executable $npm -Arguments @('run', 'test:camera')
Invoke-Checked -Label 'Style compatibility boundary' -Executable $npm -Arguments @('run', 'test:styles')
Invoke-Checked -Label 'Dashboard chart data' -Executable $npm -Arguments @('run', 'test:dashboard')
Invoke-Checked -Label 'Confirmar locks sin cambios' -Executable 'git' -Arguments @(
    'diff', '--exit-code', '--', 'composer.lock', 'package-lock.json'
)

Write-Host 'PASS: baseline Web reproducible.'
