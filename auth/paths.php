<?php
declare(strict_types=1);
// Optional isolated hosting prefix. Empty preserves the existing root deployment.
function iskraBasePath(): string {
    $base=getenv('ISKRA_BASE_PATH') ?: '';
    if ($base!=='' && !preg_match('~^(/[A-Za-z0-9_-]+)+$~D',$base)) {
        http_response_code(503);exit('Hosting path is not configured correctly');
    }
    return $base;
}
function iskraUrl(string $path): string {
    return iskraBasePath().$path;
}
