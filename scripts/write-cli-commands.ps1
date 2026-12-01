#******************************************************************************
#*
#*  Project : nginx-manager-2.0
#*  File    : write-cli-commands.ps1
#*  Date    : 26/11/2026
#*  Author  : Semansys Development Team
#*
#*  Copyright (c) 2026
#*  Tel: +91 97863 37914
#*  Email: dev.digiboost.muthu@gmail.com
#*  All rights reserved, see the LICENSE file for more information.
#*
#******************************************************************************

<#
.SYNOPSIS
    Writes the terminal commands php72, php74, php85, ... into CLI_BIN_DIR (.env).

.DESCRIPTION
    One command per installed PHP version, for cmd / PowerShell (php85.bat) and Git Bash
    (php85). Files of your own with the same name are never overwritten; commands of PHP
    versions that are gone are removed. The same happens on every start-all and after every
    PHP install - this script is for the Settings page ("Save Changes"). Does nothing while
    CLI_BIN_DIR is empty.

.NOTES
    Requires Admin : no (only if CLI_BIN_DIR is a protected folder)
    Called by      : manager/src/Controllers/SettingsController.php
    Encoding       : ASCII only.
#>
[CmdletBinding()]
param()

$ErrorActionPreference = 'Stop'
Import-Module (Join-Path $PSScriptRoot 'lib\Common.psm1') -Force
[void](Get-ManagerEnv)
try {
    $r = Update-CliCommands
    if (-not $r) { Write-Output 'Terminal commands are off (no folder set).'; exit 0 }
    Write-Output (Format-CliCommandsResult $r)
    if (@($r.Removed).Count) { Write-Output ('Removed (PHP version gone): ' + (@($r.Removed) -join ', ')) }
    exit 0
} catch {
    Write-Output ('Terminal commands not written: ' + $_.Exception.Message)
    exit 1
}
