$ErrorActionPreference = 'Stop'
$name = 'InstaFeedback Daily Database Backup'
$root = Split-Path $PSScriptRoot
$action = New-ScheduledTaskAction -Execute 'C:\xampp\php\php.exe' -Argument 'artisan backup:database' -WorkingDirectory $root
$trigger = New-ScheduledTaskTrigger -Daily -At '21:00'
$principal = New-ScheduledTaskPrincipal -UserId ([Security.Principal.WindowsIdentity]::GetCurrent().Name) -LogonType Interactive -RunLevel Limited
$settings = New-ScheduledTaskSettingsSet -StartWhenAvailable -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 30)
Register-ScheduledTask -TaskName $name -Action $action -Trigger $trigger -Principal $principal -Settings $settings -Description 'Encrypted local PostgreSQL backup for InstaFeedback' | Out-Null
Get-ScheduledTaskInfo -TaskName $name | Select-Object TaskName, NextRunTime
