<#
.SYNOPSIS
    Deploy Calyx: push to GitHub, then pull on the cPanel server over SSH.

.DESCRIPTION
    GitHub Actions can't reach the host, so deploys run from this machine:
      1. Checks the working tree is clean and pushes the branch to GitHub.
      2. SSHes to the server, fast-forwards the checkout to origin/<branch>.
      3. Runs deploy/remote-deploy.sh there (composer if needed, optional
         migrations, cache clear).
    Server details live in deploy/deploy.config.psd1 (gitignored).
    Copy deploy/deploy.config.example.psd1 to create it.

.EXAMPLE
    .\deploy\deploy.ps1
.EXAMPLE
    .\deploy\deploy.ps1 -Migrate
.EXAMPLE
    .\deploy\deploy.ps1 -Assets    # also run `npm run build` and upload public/build
#>
[CmdletBinding()]
param(
    [switch]$Migrate,     # run `php artisan migrate --force` on the server
    [switch]$Assets,      # build Vite assets locally and upload public/build
    [switch]$NoComposer,  # never run composer on the server
    [switch]$SkipPush     # deploy what is already on GitHub
)

$ErrorActionPreference = 'Stop'
$repoRoot = Split-Path -Parent $PSScriptRoot
$configPath = Join-Path $PSScriptRoot 'deploy.config.psd1'

if (-not (Test-Path $configPath)) {
    throw "Missing $configPath. Copy deploy.config.example.psd1 to deploy.config.psd1 and fill it in."
}
$cfg = Import-PowerShellDataFile $configPath
foreach ($key in 'SshHost', 'AppDir') {
    if (-not $cfg[$key]) { throw "deploy.config.psd1 is missing '$key'." }
}
$branch = if ($cfg.Branch) { $cfg.Branch } else { 'main' }
$php = if ($cfg.PhpBin) { $cfg.PhpBin } else { 'php' }

function Write-Step($msg) { Write-Host "`n==> $msg" -ForegroundColor Cyan }
function Invoke-Native {
    param([string]$Exe, [string[]]$Arguments)
    # git/ssh write progress to stderr; under 'Stop' PowerShell 5.1 would treat
    # that as a terminating error. Rely on the exit code instead.
    $ErrorActionPreference = 'Continue'
    & $Exe @Arguments 2>&1 | ForEach-Object { "$_" }
    if ($LASTEXITCODE -ne 0) { throw "$Exe failed with exit code $LASTEXITCODE" }
}

Push-Location $repoRoot
try {
    $current = (git rev-parse --abbrev-ref HEAD).Trim()
    if ($current -ne $branch) { throw "You are on '$current'; deploys go from '$branch'." }

    if (-not $SkipPush) {
        if (git status --porcelain) {
            throw "Uncommitted changes. Commit or stash them before deploying."
        }
        Write-Step "Pushing $branch to GitHub"
        Invoke-Native git @('push', 'origin', $branch)
    }
    $commit = (git rev-parse --short HEAD).Trim()

    if ($Assets) {
        Write-Step "Building front-end assets"
        Invoke-Native npm @('run', 'build')
    }

    Write-Step "Deploying $commit to $($cfg.SshHost):$($cfg.AppDir)"
    $migrateFlag = if ($Migrate) { '1' } else { '0' }
    $composerFlag = if ($NoComposer) { '0' } else { '1' }
    # Pull first, then run the (now up-to-date) remote script.
    # No double quotes here: Windows PowerShell 5.1 mangles them in native args.
    $remote = @(
        'set -e'
        "cd $($cfg.AppDir)"
        'BEFORE=$(git rev-parse HEAD)'
        'git fetch --prune origin'
        "git checkout $branch"
        "git merge --ff-only origin/$branch"
        "bash deploy/remote-deploy.sh `$BEFORE '$php' $migrateFlag $composerFlag"
    ) -join ' && '
    Invoke-Native ssh @($cfg.SshHost, $remote)

    if ($Assets) {
        Write-Step "Uploading public/build"
        Invoke-Native scp @('-r', 'public/build', "$($cfg.SshHost):$($cfg.AppDir)/public/")
    }

    Write-Host "`nDeployed $commit." -ForegroundColor Green
    if ($cfg.SiteUrl) { Write-Host "Check: $($cfg.SiteUrl)" }
}
finally {
    Pop-Location
}
