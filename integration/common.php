<?php
declare(strict_types=1);
// A3 v0.4 implementation. Deployment and joint release confirmation remain gated.
function integrationDb(): PDO {
    if (getenv('ISKRA_INTEGRATION_ENABLED') !== 'true') throw new RuntimeException('Integration disabled', 404);
    require __DIR__ . '/../config/db.php';
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
    $pdo->exec('SET search_path TO "Iskra", public');
    return $pdo;
}
function integrationQuery(PDO $db, string $sql, array $params = []): PDOStatement {
    $s=$db->prepare($sql); $s->execute($params); return $s;
}
function integrationKey(): string {
    $key=getenv('ISKRA_INBOUND_KEY');
    if (!$key || strlen($key)<32) throw new RuntimeException('Integration not configured',503);
    return $key;
}
function integrationAuthenticate(): void {
    if (!hash_equals('Bearer '.integrationKey(), $_SERVER['HTTP_AUTHORIZATION'] ?? '')) throw new RuntimeException('Unauthorised',401);
}
function integrationUuid(string $value): string {
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-8][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',$value)) throw new RuntimeException('Invalid identifier',400);
    return $value;
}
function integrationBody(array $keys): array {
    $raw=file_get_contents('php://input',false,null,0,16385);
    if (strlen($raw)>16384) throw new RuntimeException('Request too large',413);
    $body=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if (!is_array($body) || array_diff(array_keys($body),$keys) || array_diff($keys,array_keys($body))) throw new RuntimeException('Invalid request fields',400);
    return $body;
}
function integrationActivity(PDO $db, int $id, ?int $teacher=null): array {
    $sql='SELECT a.*,w.teacher_id,u.role FROM cooking_activities a JOIN workshops w ON w.id=a.workshop_id JOIN users u ON u.id=w.teacher_id WHERE a.id=:id';
    $params=['id'=>$id]; if ($teacher!==null) { $sql.=' AND w.teacher_id=:teacher'; $params['teacher']=$teacher; }
    $a=integrationQuery($db,$sql,$params)->fetch(PDO::FETCH_ASSOC);
    if (!$a || strtoupper($a['role'])!=='TEACHER') throw new RuntimeException('Activity unavailable',404);
    return $a;
}
function integrationContext(PDO $db, array $a): array {
    $rows=integrationQuery($db,'SELECT ingredient_name,quantity,unit FROM cooking_activity_ingredients WHERE cooking_activity_id=:id ORDER BY sort_order,id',['id'=>$a['id']])->fetchAll(PDO::FETCH_ASSOC);
    if (!$rows || count($rows)>20 || $a['servings']>100 || !$a['recipe_title']) throw new RuntimeException('Recipe outside initial integration limits',422);
    return ['id'=>(string)$a['id'],'workshopRef'=>(string)$a['workshop_id'],'title'=>$a['title'],'task'=>$a['pedagogical_description'],'servings'=>(int)$a['servings'],'version'=>(int)$a['integration_version'],
        'recipe'=>['title'=>$a['recipe_title'],'instructions'=>$a['recipe_instructions'] ?? '', 'ingredients'=>array_map(fn($i)=>['name'=>$i['ingredient_name'],'quantity'=>(float)$i['quantity'],'unit'=>$i['unit']],$rows)]];
}
function integrationIssueCode(PDO $db, int $activity, int $teacher): string {
    if (getenv('ISKRA_INTEGRATION_ENABLED')!=='true') throw new RuntimeException('Integration disabled',404);
    $a=integrationActivity($db,$activity,$teacher); integrationContext($db,$a);
    $code=bin2hex(random_bytes(24));
    integrationQuery($db,"INSERT INTO integration_codes(code_hash,activity_id,teacher_id,expires_at) VALUES(:hash,:activity,:teacher,now()+interval '5 minutes')",['hash'=>hash('sha256',$code),'activity'=>$activity,'teacher'=>$teacher]);
    return $code;
}
function integrationRedeem(PDO $db, string $code, string $key): array {
    integrationUuid($key);
    if (!preg_match('/^[a-f0-9]{48}$/',$code)) throw new RuntimeException('Invalid code',400);
    // Bound attempts even for clients holding the application credential.
    $attempt=integrationQuery($db,"INSERT INTO integration_attempts(bucket,attempts,reset_at) VALUES('redeem',1,now()+interval '1 minute') ON CONFLICT(bucket) DO UPDATE SET attempts=CASE WHEN integration_attempts.reset_at<now() THEN 1 ELSE integration_attempts.attempts+1 END, reset_at=CASE WHEN integration_attempts.reset_at<now() THEN now()+interval '1 minute' ELSE integration_attempts.reset_at END RETURNING attempts")->fetchColumn();
    if ($attempt>60) throw new RuntimeException('Too many requests',429);
    $hash=hash('sha256',$code); $grant=hash_hmac('sha256',$key.':'.$hash,integrationKey());
    $db->beginTransaction();
    try {
        $row=integrationQuery($db,'SELECT *,expires_at>now() AS valid_code,grant_expires_at>now() AS valid_grant FROM integration_codes WHERE code_hash=:hash FOR UPDATE',['hash'=>$hash])->fetch(PDO::FETCH_ASSOC);
        if (!$row) throw new RuntimeException('Code unavailable',403);
        if ($row['redemption_key']) {
            if ($row['redemption_key']!==$key || !$row['valid_grant'] || !hash_equals((string)$row['grant_hash'],hash('sha256',$grant))) throw new RuntimeException('Code consumed or grant expired',403);
        } else {
            if (!$row['valid_code']) throw new RuntimeException('Code expired',403);
            integrationQuery($db,"UPDATE integration_codes SET redemption_key=:key,grant_hash=:grant,grant_expires_at=now()+interval '24 hours' WHERE code_hash=:hash",['key'=>$key,'grant'=>hash('sha256',$grant),'hash'=>$hash]);
        }
        $a=integrationActivity($db,(int)$row['activity_id'],(int)$row['teacher_id']);
        $context=integrationContext($db,$a);
        $expiry=integrationQuery($db,'SELECT grant_expires_at FROM integration_codes WHERE code_hash=:hash',['hash'=>$hash])->fetchColumn();
        $db->commit();
        return ['grantRef'=>$grant,'adultRef'=>(string)$a['teacher_id'],'expiresAt'=>(new DateTimeImmutable($expiry))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z'),'activity'=>$context];
    } catch (Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
}
function integrationGrant(PDO $db, string $grant, int $activity): array {
    if (!preg_match('/^[a-f0-9]{64}$/',$grant)) throw new RuntimeException('Invalid grant',403);
    $row=integrationQuery($db,'SELECT teacher_id FROM integration_codes WHERE grant_hash=:hash AND activity_id=:activity AND grant_expires_at>now()',['hash'=>hash('sha256',$grant),'activity'=>$activity])->fetch(PDO::FETCH_ASSOC);
    if (!$row) throw new RuntimeException('Grant unavailable or expired',403);
    return integrationActivity($db,$activity,(int)$row['teacher_id']);
}
function integrationReview(array $row): array {
    return ['activityId'=>(string)$row['activity_id'],'analysisId'=>$row['analysis_id'],'status'=>$row['status'],'comment'=>$row['comment'],'version'=>(int)$row['review_version'],'updatedAt'=>(new DateTimeImmutable($row['updated_at']))->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z')];
}
function integrationDelete(PDO $db, int $activity, int $teacher): void {
    $db->beginTransaction();
    try {
        // Validate ownership BEFORE deleting any child; parent and child writes atomic.
        integrationActivity($db,$activity,$teacher);
        integrationQuery($db,'DELETE FROM cooking_activity_ingredients WHERE cooking_activity_id=:id AND EXISTS(SELECT 1 FROM cooking_activities a JOIN workshops w ON w.id=a.workshop_id WHERE a.id=:id2 AND w.teacher_id=:teacher)',['id'=>$activity,'id2'=>$activity,'teacher'=>$teacher]);
        integrationQuery($db,'DELETE FROM cooking_activities WHERE id=:id AND workshop_id IN(SELECT id FROM workshops WHERE teacher_id=:teacher)',['id'=>$activity,'teacher'=>$teacher]);
        $db->commit();
    } catch(Throwable $e) { if($db->inTransaction())$db->rollBack(); throw $e; }
}
function integrationFeedback(PDO $db, int $activity, int $teacher, string $comment, string $rating): void {
    integrationActivity($db,$activity,$teacher);
    $comment=trim($comment);
    if ($comment==='' || mb_strlen($comment)>2000 || !in_array($rating,['Positive','Needs Follow-Up','Needs Adjustment'],true)) throw new RuntimeException('Invalid feedback',422);
    $s=integrationQuery($db,"UPDATE integration_analyses SET status='reviewed',comment=:comment,rating=:rating,review_version=review_version+1,updated_at=now() WHERE activity_id=:activity AND EXISTS(SELECT 1 FROM cooking_activities a JOIN workshops w ON w.id=a.workshop_id WHERE a.id=:id AND w.teacher_id=:teacher)",['comment'=>$comment,'rating'=>$rating,'activity'=>$activity,'id'=>$activity,'teacher'=>$teacher]);
    if (!$s->rowCount()) throw new RuntimeException('Confirm nutritional analysis first',409);
}

function integrationValidateSnapshot(array $s, int $activity, string $analysis): void {
    if (($s['id']??null)!==$analysis || ($s['activityId']??null)!==(string)$activity || ($s['status']??null)!=='confirmed' || ($s['version']??null)!==1 || !isset($s['confirmedAt']) || !is_string($s['confirmedAt']) || strtotime($s['confirmedAt'])===false || !is_numeric($s['servings']??null) || $s['servings']<=0 || $s['servings']>100 || !is_array($s['items']??null) || count($s['items'])<1 || count($s['items'])>20) throw new RuntimeException('Invalid confirmed snapshot',502);
    $sum=['kcal'=>0,'proteinG'=>0,'carbohydrateG'=>0,'fatG'=>0];
    foreach($s['items'] as $i) {
        if (!is_string($i['name']??null) || trim($i['name'])==='' || !in_array($i['unit']??null,['g','ml'],true) || !is_numeric($i['quantity']??null) || $i['quantity']<=0 || $i['quantity']>100000 || !in_array($i['source']??null,['portfir_insa','usda_food_data_central','open_food_facts'],true) || !is_string($i['sourceRef']??null) || !is_string($i['sourceUrl']??null) || !str_starts_with($i['sourceUrl'],'https://') || !isset($i['retrievedAt']) || strtotime($i['retrievedAt'])===false || ($i['basis']??null)!==($i['unit']==='ml'?'100ml':'100g')) throw new RuntimeException('Invalid nutritional reference',502);
        foreach($sum as $n=>$_) {
            $v=$i['per100'][$n]??null; $t=$i['totals'][$n]??null;
            if (!is_numeric($v) || !is_numeric($t) || !is_finite((float)$v) || !is_finite((float)$t) || $v<0 || $t<0 || abs(round($v*$i['quantity']/100,2)-$t)>0.02) throw new RuntimeException('Invalid nutritional calculation',502);
            $sum[$n]+=$t;
        }
    }
    foreach($sum as $n=>$v) if (!is_numeric($s['totals'][$n]??null) || !is_numeric($s['perServing'][$n]??null) || abs($s['totals'][$n]-$v)>0.03 || abs($s['perServing'][$n]-round($v/$s['servings'],2))>0.03) throw new RuntimeException('Invalid nutritional totals',502);
}
function integrationFetchSnapshot(int $activity, string $analysis, string $grant): array {
    $origin=getenv('NUTRIFLOW_API_ORIGIN'); $key=getenv('ISKRA_OUTBOUND_KEY');
    if (!$origin || !preg_match('~^https://[a-zA-Z0-9.-]+(?::[0-9]+)?$~',$origin) || !$key || strlen($key)<32) throw new RuntimeException('Callback not configured',503);
    $ch=curl_init($origin.'/api/integration/v1/analyses/'.rawurlencode($analysis));
    $body='';
    curl_setopt_array($ch,[CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$key,'X-Activity-Grant: '.$grant],CURLOPT_CONNECTTIMEOUT_MS=>1000,CURLOPT_TIMEOUT_MS=>5000,CURLOPT_FOLLOWLOCATION=>false,CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_SSL_VERIFYPEER=>true,CURLOPT_SSL_VERIFYHOST=>2,CURLOPT_WRITEFUNCTION=>function($ch,$chunk)use(&$body){ if(strlen($body)+strlen($chunk)>128000)return 0; $body.=$chunk;return strlen($chunk);}]);
    $ok=curl_exec($ch); $status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);curl_close($ch);
    if ($ok===false || $status!==200) throw new RuntimeException('NutriFlow temporarily unavailable; retry the same submission',502);
    $s=json_decode($body,true,32,JSON_THROW_ON_ERROR); if(!is_array($s))throw new RuntimeException('Invalid snapshot',502);integrationValidateSnapshot($s,$activity,$analysis);return $s;
}
function integrationAssociate(PDO $db, int $activity, string $grant, array $body, string $key, ?callable $fetch=null): array {
    integrationUuid($key);
    if (!is_string($body['analysisId']??null)) throw new RuntimeException('Invalid analysis identifier',400);
    integrationUuid($body['analysisId']);
    if (($body['analysisVersion']??null)!==1 || !is_int($body['activityVersion']??null)) throw new RuntimeException('Invalid version',400);
    $a=integrationGrant($db,$grant,$activity);
    $existing=integrationQuery($db,'SELECT * FROM integration_analyses WHERE activity_id=:id',['id'=>$activity])->fetch(PDO::FETCH_ASSOC);
    if ($existing) {
        if($existing['analysis_id']!==$body['analysisId'] || $existing['idempotency_key']!==$key || (int)$existing['activity_version']!==$body['activityVersion']) throw new RuntimeException('Analysis already associated',409);
        return integrationReview($existing);
    }
    if ((int)$a['integration_version']!==$body['activityVersion']) throw new RuntimeException('Activity changed; refresh before confirmation',409);
    // No SQL transaction or PHP session lock while calling NutriFlow.
    $snapshot=$fetch ? $fetch($activity,$body['analysisId'],$grant) : integrationFetchSnapshot($activity,$body['analysisId'],$grant);
    integrationValidateSnapshot($snapshot,$activity,$body['analysisId']);
    $db->beginTransaction();
    try {
        integrationQuery($db,'SELECT id FROM cooking_activities WHERE id=:id FOR UPDATE',['id'=>$activity]);
        $now=integrationGrant($db,$grant,$activity);
        if((int)$now['integration_version']!==$body['activityVersion']) throw new RuntimeException('Activity changed during callback',409);
        integrationQuery($db,'INSERT INTO integration_analyses(activity_id,analysis_id,activity_version,idempotency_key,snapshot) VALUES(:activity,:analysis,:version,:key,CAST(:snapshot AS jsonb)) ON CONFLICT(activity_id) DO NOTHING',['activity'=>$activity,'analysis'=>$body['analysisId'],'version'=>$body['activityVersion'],'key'=>$key,'snapshot'=>json_encode($snapshot,JSON_THROW_ON_ERROR)]);
        $row=integrationQuery($db,'SELECT * FROM integration_analyses WHERE activity_id=:id',['id'=>$activity])->fetch(PDO::FETCH_ASSOC);
        if($row['analysis_id']!==$body['analysisId'] || $row['idempotency_key']!==$key) throw new RuntimeException('Concurrent association conflict',409);
        $db->commit();return integrationReview($row);
    } catch(Throwable $e) { if($db->inTransaction())$db->rollBack();throw $e; }
}
