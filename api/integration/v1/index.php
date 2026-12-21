<?php
declare(strict_types=1);
require_once __DIR__.'/../../../integration/common.php';
require_once __DIR__.'/../../../auth/paths.php';
date_default_timezone_set('UTC');
header('Content-Type: application/json');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try {
    if(getenv('ISKRA_INTEGRATION_ENABLED')!=='true')throw new RuntimeException('Integration disabled',404);
    integrationAuthenticate(); $db=integrationDb();
    $path=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);$base=iskraBasePath();
    if($base!=='' && !str_starts_with($path,$base.'/'))throw new RuntimeException('Not found',404);
    $path=substr($path,strlen($base));$method=$_SERVER['REQUEST_METHOD'];
    if($path==='/api/integration/v1/activity-grants/redeem' && $method==='POST') {
        $body=integrationBody(['code']);
        if(!is_string($body['code']))throw new RuntimeException('Invalid code',400);
        $result=integrationRedeem($db,$body['code'],$_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
    } elseif(preg_match('~^/api/integration/v1/activities/([1-9][0-9]*)/(analysis|review)$~',$path,$m)) {
        $id=(int)$m[1];$grant=$_SERVER['HTTP_X_ACTIVITY_GRANT']??'';
        if($m[2]==='analysis' && $method==='POST')$result=integrationAssociate($db,$id,$grant,integrationBody(['analysisId','analysisVersion','activityVersion']),$_SERVER['HTTP_IDEMPOTENCY_KEY']??'');
        elseif($m[2]==='review' && $method==='GET') {
            integrationGrant($db,$grant,$id);
            $row=integrationQuery($db,'SELECT * FROM integration_analyses WHERE activity_id=:id',['id'=>$id])->fetch(PDO::FETCH_ASSOC);
            if(!$row)throw new RuntimeException('Analysis not associated',404);$result=integrationReview($row);
        } else throw new RuntimeException('Method not allowed',405);
    } else throw new RuntimeException('Not found',404);
    echo json_encode($result,JSON_THROW_ON_ERROR);
} catch(Throwable $e) {
    $status=$e instanceof RuntimeException && in_array($e->getCode(),[400,401,403,404,405,409,413,422,429,502,503],true)?$e->getCode():500;
    if($e instanceof JsonException)$status=400;
    if($e instanceof PDOException && $e->getCode()==='23505')$status=409;
    http_response_code($status);if($status===429)header('Retry-After: 60');
    // No request bodies, credentials, exception strings or personal data in output/logs.
    echo json_encode(['code'=>'INTEGRATION_ERROR','message'=>'Integration request could not be completed. Saved work is preserved.','requestId'=>bin2hex(random_bytes(8))]);
}
