[CmdletBinding()]
param(
    [string]$PhpPath = 'php',
    [ValidateSet('LocalCommandRegistrationTest.php', 'ControlAuthorityStorageTest.php', 'AutomationFeedSnapshotTest.php', 'AutomationRegistrationTest.php', 'AutomationOmissionTest.php', 'TimedAutomationOmissionTest.php', 'PolicyAutomationOmissionTest.php', 'All')]
    [string]$TestFile = 'LocalCommandRegistrationTest.php',
    [string]$TestFilter = '',
    [switch]$LinuxPhp
)

$ErrorActionPreference = 'Stop'
$web = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$installer = Join-Path $web '../Desktop/database/scripts/install/install-core.ps1'
if (-not (Test-Path $installer)) { throw 'Canonical Desktop Core installer is required.' }
$marker = [guid]::NewGuid().ToString()
$container = 'hydrobox-local-registration-api-' + $marker
$created = $false
$names = @('HYDROBOX_LOCAL_COMMAND_TEST_PORT', 'HYDROBOX_LOCAL_COMMAND_TEST_MARKER', 'APP_ENV', 'DB_CONNECTION', 'DB_DATABASE')
$previous = @{}
foreach ($name in $names) { $previous[$name] = [Environment]::GetEnvironmentVariable($name, 'Process') }
Push-Location $web
try {
    docker run -d --rm --name $container --label "hydrobox.test-marker=$marker" `
        --tmpfs /var/lib/mysql:rw,size=512m -e MARIADB_ALLOW_EMPTY_ROOT_PASSWORD=1 `
        -p 127.0.0.1::3306 mariadb:10.6.23 | Out-Null
    if ($LASTEXITCODE -ne 0) { throw 'Cannot create disposable MariaDB.' }
    $created = $true
    $ready = $false
    for ($i = 0; $i -lt 60; $i++) {
        $state = docker exec $container mariadb -uroot -N -B -e 'SELECT @@skip_networking;' 2>$null
        if ($LASTEXITCODE -eq 0 -and $state -eq '0') { $ready = $true; break }
        Start-Sleep -Seconds 1
    }
    if (-not $ready) { throw 'Disposable MariaDB did not become ready.' }
    & $installer -ContainerName $container
    "CREATE TABLE hydrobox.fixture_guard (marker VARCHAR(36) NOT NULL); INSERT INTO hydrobox.fixture_guard VALUES ('$marker');" |
        docker exec -i $container mariadb -uroot
    if ($LASTEXITCODE -ne 0) { throw 'Cannot create disposable fixture guard.' }
    $binding = docker port $container 3306/tcp
    if ($LASTEXITCODE -ne 0 -or $binding -notmatch '^127\.0\.0\.1:([0-9]+)$') { throw 'Expected a random loopback port.' }
    $env:HYDROBOX_LOCAL_COMMAND_TEST_PORT = $Matches[1]
    $env:HYDROBOX_LOCAL_COMMAND_TEST_MARKER = $marker
    $env:APP_ENV = 'testing'
    $env:DB_CONNECTION = 'sqlite'
    $env:DB_DATABASE = ':memory:'
    $testArguments = @('vendor/bin/pest')
    if ($TestFile -eq 'All') {
        $testArguments += @('tests/Integration/LocalCommandRegistrationTest.php', 'tests/Integration/ControlAuthorityStorageTest.php', 'tests/Integration/AutomationFeedSnapshotTest.php', 'tests/Integration/AutomationRegistrationTest.php', 'tests/Integration/AutomationOmissionTest.php', 'tests/Integration/TimedAutomationOmissionTest.php', 'tests/Integration/PolicyAutomationOmissionTest.php')
    } else {
        $testArguments += "tests/Integration/$TestFile"
    }
    $testArguments += '--colors=never'
    if ($TestFilter) { $testArguments += @('--filter', $TestFilter) }
    if ($LinuxPhp) {
        # Same owned disposable DB, accessed only within its network namespace.
        docker run --rm --network "container:$container" `
            -e APP_ENV=testing -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: `
            -e HYDROBOX_LOCAL_COMMAND_TEST_PORT=3306 -e "HYDROBOX_LOCAL_COMMAND_TEST_MARKER=$marker" `
            -v "${web}:/app:ro" -w /app hydrobox-accounts-php83:local `
            @testArguments
    } else {
        & $PhpPath @testArguments
    }
    if ($LASTEXITCODE -ne 0) { throw 'Local command MariaDB integration failed.' }
} finally {
    if ($created) {
        $owned = docker inspect -f '{{ index .Config.Labels "hydrobox.test-marker" }}' $container
        if ($LASTEXITCODE -eq 0 -and $owned -eq $marker -and $container -match '^hydrobox-local-registration-api-[0-9a-f-]{36}$') {
            docker rm -f -v $container | Out-Null
        } else { Write-Warning 'Ownership check failed: disposable container preserved.' }
    }
    foreach ($name in $names) { [Environment]::SetEnvironmentVariable($name, $previous[$name], 'Process') }
    Pop-Location
}
