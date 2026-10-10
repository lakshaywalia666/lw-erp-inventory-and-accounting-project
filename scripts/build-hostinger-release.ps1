param(
    [string]$OutputPath = "release/hostinger"
)

$ErrorActionPreference = 'Stop'
$projectRoot = (Resolve-Path (Join-Path $PSScriptRoot '..')).Path
$workspaceRoot = (Resolve-Path (Join-Path $projectRoot '../..')).Path
$publicSource = Join-Path $workspaceRoot 'public_html'
$target = [System.IO.Path]::GetFullPath((Join-Path $projectRoot $OutputPath))
$rootPrefix = $projectRoot.TrimEnd([System.IO.Path]::DirectorySeparatorChar) + [System.IO.Path]::DirectorySeparatorChar

if (-not $target.StartsWith($rootPrefix, [System.StringComparison]::OrdinalIgnoreCase) -or $target -eq $projectRoot) {
    throw 'OutputPath must be a child directory inside this project.'
}

if (Test-Path -LiteralPath $target) {
    Remove-Item -LiteralPath $target -Recurse -Force
}

$privateTarget = Join-Path $target 'private/business-erp'
$publicTarget = Join-Path $target 'public_html'
New-Item -ItemType Directory -Path $privateTarget, $publicTarget -Force | Out-Null

& robocopy $projectRoot $privateTarget /E /XD public node_modules vendor .git release storage /XF .env .phpunit.result.cache *.sqlite *.sqlite-shm *.sqlite-wal | Out-Null
if ($LASTEXITCODE -gt 7) { throw "Private application copy failed with robocopy code $LASTEXITCODE." }

$runtimeDirectories = @(
    'storage/app/private/backups',
    'storage/app/private/documents',
    'storage/app/public',
    'storage/framework/cache/data',
    'storage/framework/sessions',
    'storage/framework/testing',
    'storage/framework/views',
    'storage/logs',
    'bootstrap/cache'
)
foreach ($directory in $runtimeDirectories) {
    New-Item -ItemType Directory -Path (Join-Path $privateTarget $directory) -Force | Out-Null
}

if (-not (Test-Path -LiteralPath (Join-Path $publicSource 'build/manifest.json'))) {
    throw 'Build frontend assets with pnpm build before packaging the release.'
}
& robocopy $publicSource $publicTarget /E /XD storage /XF index.php | Out-Null
if ($LASTEXITCODE -gt 7) { throw "Public asset copy failed with robocopy code $LASTEXITCODE." }

Copy-Item -LiteralPath (Join-Path $projectRoot 'deploy/hostinger/public_html/index.php') -Destination (Join-Path $publicTarget 'index.php') -Force
Copy-Item -LiteralPath (Join-Path $projectRoot 'deploy/hostinger/public_html/.htaccess') -Destination (Join-Path $publicTarget '.htaccess') -Force
Copy-Item -LiteralPath (Join-Path $projectRoot 'deploy/hostinger/README.md') -Destination (Join-Path $target 'DEPLOYMENT.md') -Force
Copy-Item -LiteralPath (Join-Path $projectRoot 'deploy/hostinger/.env.production.example') -Destination (Join-Path $privateTarget '.env.hostinger.example') -Force

Add-Type -AssemblyName System.IO.Compression.FileSystem
$privateArchive = Join-Path $target 'UPLOAD-1-private-business-erp.zip'
$publicArchive = Join-Path $target 'UPLOAD-2-public-html.zip'
[System.IO.Compression.ZipFile]::CreateFromDirectory($privateTarget, $privateArchive, [System.IO.Compression.CompressionLevel]::Optimal, $false)
[System.IO.Compression.ZipFile]::CreateFromDirectory($publicTarget, $publicArchive, [System.IO.Compression.CompressionLevel]::Optimal, $false)

Write-Host "Hostinger release created at $target"
Write-Host "Private upload: $privateArchive"
Write-Host "Public upload: $publicArchive"
