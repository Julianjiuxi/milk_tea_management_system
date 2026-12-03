$ErrorActionPreference='Stop'
$project=(Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path.Replace('\','/')
$work=Join-Path $project 'tmp/apache'
$prefix=Join-Path $work 'test-httpd.conf'
$template=[IO.File]::ReadAllText((Join-Path $project 'deploy/apache/dual-database.conf.template'))
$site=$template.Replace('__PROJECT__',$project).Replace('__LOGS__',"$project/tmp/apache/test-logs").Replace('__BASE_PORT__','18880').Replace('__DEMO_PORT__','18881').Replace('__BASE_DB__','milk_tea_apache_base_test').Replace('__DEMO_DB__','milk_tea_apache_demo_test')
New-Item -ItemType Directory -Path (Join-Path $work 'test-logs') -Force | Out-Null
$config=@"
ServerRoot "D:/xampp/apache"
ServerName 127.0.0.1
PidFile "$project/tmp/apache/test-httpd.pid"
ErrorLog "$project/tmp/apache/test-logs/error.log"
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule dir_module modules/mod_dir.so
LoadModule mime_module modules/mod_mime.so
LoadModule env_module modules/mod_env.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule setenvif_module modules/mod_setenvif.so
LoadFile "D:/xampp/php/php8ts.dll"
LoadFile "D:/xampp/php/libpq.dll"
LoadFile "D:/xampp/php/libsqlite3.dll"
LoadModule php_module "D:/xampp/php/php8apache2_4.dll"
PHPINIDir "D:/xampp/php"
TypesConfig "D:/xampp/apache/conf/mime.types"
DirectoryIndex index.html index.php
ThreadsPerChild 16
AcceptFilter http none
<Directory />
    Options FollowSymLinks
    AllowOverride None
    Require all denied
</Directory>
<FilesMatch "\.php$">
    SetHandler application/x-httpd-php
</FilesMatch>
$site
"@
[IO.File]::WriteAllText($prefix,$config,[Text.UTF8Encoding]::new($false))
& 'D:\xampp\apache\bin\httpd.exe' -t -f $prefix
if($LASTEXITCODE -ne 0){throw 'Test Apache configuration failed.'}
Write-Output "Prepared isolated test configuration: $prefix"
Write-Output 'Only start this with the two named _test fixture databases; ports 18880 and 18881.'
