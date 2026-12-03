[CmdletBinding()]
param(
    [string] $OutputPath
)

Add-Type -AssemblyName System.IO.Compression
Add-Type -AssemblyName System.IO.Compression.FileSystem
$ErrorActionPreference = 'Stop'
$projectRoot = [System.IO.Path]::GetFullPath((Resolve-Path (Join-Path $PSScriptRoot '..')).Path).TrimEnd('\')

if ([string]::IsNullOrWhiteSpace($OutputPath)) {
    $OutputPath = Join-Path $projectRoot ('dist\HotelHub-' + (Get-Date -Format 'yyyyMMdd-HHmmss') + '.zip')
} elseif (-not [System.IO.Path]::IsPathRooted($OutputPath)) {
    $OutputPath = Join-Path $projectRoot $OutputPath
}
$archivePath = [System.IO.Path]::GetFullPath($OutputPath)
$archiveParent = Split-Path -Parent $archivePath
if (-not (Test-Path -LiteralPath $archiveParent)) {
    New-Item -ItemType Directory -Path $archiveParent -Force | Out-Null
}
if (Test-Path -LiteralPath $archivePath) {
    throw "Output archive already exists: $archivePath"
}

$excludedDirectories = @(
    '.git', 'vendor', 'node_modules', '.phpunit.cache', 'cache', 'caches',
    'logs', 'dist', 'archives', 'archive', '.idea', '.vscode', '.vscode-test', '.fleet', '.vs', '.history', '.docker-data', 'docker-data',
    'test-artifacts', 'test-data', '__pycache__'
)
$excludedExtensions = @('.zip', '.7z', '.rar', '.tar', '.gz', '.sqlite', '.sqlite3', '.db-test')
$stream = [System.IO.Compression.ZipFile]::Open($archivePath, [System.IO.Compression.ZipArchiveMode]::Create)
try {
    $pendingDirectories = [System.Collections.Generic.Stack[string]]::new()
    $pendingDirectories.Push($projectRoot)
    while ($pendingDirectories.Count -gt 0) {
        $directory = $pendingDirectories.Pop()
        foreach ($entry in [System.IO.Directory]::EnumerateFileSystemEntries($directory)) {
            $attributes = [System.IO.File]::GetAttributes($entry)
            $name = [System.IO.Path]::GetFileName($entry)
            $fullPath = [System.IO.Path]::GetFullPath($entry)
            if ([string]::Equals($fullPath, $archivePath, [System.StringComparison]::OrdinalIgnoreCase)) {
                continue
            }
            if (($attributes -band [System.IO.FileAttributes]::Directory) -ne 0) {
                if ($excludedDirectories -notcontains $name) {
                    $pendingDirectories.Push($entry)
                }
                continue
            }

            $extension = [System.IO.Path]::GetExtension($name).ToLowerInvariant()
            if ($name.StartsWith('.env', [System.StringComparison]::OrdinalIgnoreCase) -or
                $excludedExtensions -contains $extension -or
                $name.EndsWith('.log', [System.StringComparison]::OrdinalIgnoreCase) -or
                $name -match '_test\.(sql|dump)$') {
                continue
            }

            $relativePath = $fullPath.Substring($projectRoot.Length).TrimStart('\')
            $archiveEntry = $relativePath.Replace('\', '/')
            [System.IO.Compression.ZipFileExtensions]::CreateEntryFromFile(
                $stream,
                $entry,
                $archiveEntry,
                [System.IO.Compression.CompressionLevel]::Optimal
            ) | Out-Null
        }
    }
}
finally {
    $stream.Dispose()
}

Write-Output "Created package: $archivePath"