# Run in an ELEVATED PowerShell. Installs SQL Server 2025 Developer (engine only), mixed mode, TCP on.
$ErrorActionPreference = 'Stop'
$dir = "$env:TEMP\sqlsetup"; New-Item -ItemType Directory -Force $dir | Out-Null
$exe = "$dir\SQL2025-SSEI-StdDev.exe"
Invoke-WebRequest 'https://download.microsoft.com/download/77dc60d3-0139-4dad-83c8-bb52ab22db01/SQL2025-SSEI-StdDev.exe' -OutFile $exe
if ((Get-FileHash $exe -Algorithm SHA256).Hash -ne 'F2FDCEA621E29B2DD09E3802FD6FE7664A2037BED02349854CCAE96C4A03BBF1') { throw 'Hash mismatch' }
$sec = Read-Host 'Choose an sa password (complex, 8+ chars)' -AsSecureString
$pw = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($sec))
& $exe /ACTION=Install /EDITION=Developer /QUIET /IACCEPTSQLSERVERLICENSETERMS /ENU `
  /FEATURES=SQLENGINE /INSTANCENAME=MSSQLSERVER /SECURITYMODE=SQL "/SAPWD=$pw" `
  "/SQLSYSADMINACCOUNTS=$env:USERDOMAIN\$env:USERNAME" /TCPENABLED=1 /UPDATEENABLED=0
Get-Service MSSQLSERVER
