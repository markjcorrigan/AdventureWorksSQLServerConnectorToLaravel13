# Run in an ELEVATED PowerShell. Installs ODBC 18 + sqlcmd, enables TCP 1433 and mixed mode, creates laravel_user.
$ErrorActionPreference = 'Stop'
winget install --id Microsoft.msodbcsql.18 --source winget --accept-package-agreements --accept-source-agreements --silent
winget install --id Microsoft.Sqlcmd --source winget --accept-package-agreements --accept-source-agreements --silent

$base = 'HKLM:\SOFTWARE\Microsoft\Microsoft SQL Server\MSSQL17.MSSQLSERVER\MSSQLServer'
Set-ItemProperty $base -Name LoginMode -Value 2            # mixed mode
$tcp = "$base\SuperSocketNetLib\Tcp"
Set-ItemProperty $tcp -Name Enabled -Value 1
Set-ItemProperty "$tcp\IPAll" -Name TcpPort -Value '1433'
Set-ItemProperty "$tcp\IPAll" -Name TcpDynamicPorts -Value ''
Restart-Service MSSQLSERVER -Force

$sec = Read-Host 'Choose a password for laravel_user (complex, 8+ chars)' -AsSecureString
$pw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))
$env:Path += ";$env:ProgramFiles\Microsoft SQL Server\Client SDK\ODBC\180\Tools\Binn;$env:ProgramFiles\SqlCmd"
$q = "IF SUSER_ID('laravel_user') IS NULL CREATE LOGIN laravel_user WITH PASSWORD='$pw', CHECK_POLICY=OFF; SELECT name FROM sys.server_principals WHERE name='laravel_user'"
sqlcmd -S localhost -E -C -Q $q
Test-NetConnection 127.0.0.1 -Port 1433 | Select TcpTestSucceeded
