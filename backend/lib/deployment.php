<?php
declare(strict_types=1);

/** Per-request Apache SetEnv values; no process-wide putenv mutation in mod_php. */
function application_deployment(): array {
    $instance=getenv('APP_INSTANCE') ?: '';
    $readOnly=in_array(strtolower(getenv('APP_READ_ONLY') ?: ''),['1','true','yes'],true);
    $baseUrl=getenv('APP_BASE_URL') ?: '';
    // The shortcut is a local deployment setting, never an untrusted Host header.
    if (!preg_match('#^http://127\.0\.0\.1:[0-9]{1,5}/$#D',$baseUrl)) $baseUrl='';
    return ['instance'=>in_array($instance,['base','demo'],true)?$instance:'',
        'read_only'=>$readOnly,'base_url'=>$baseUrl];
}
function require_writable_application(): void {
    if (application_deployment()['read_only']) {
        throw new BusinessError('This historical demo is read-only. Use the base system to change business data.', ['code'=>'READ_ONLY'],403);
    }
}
