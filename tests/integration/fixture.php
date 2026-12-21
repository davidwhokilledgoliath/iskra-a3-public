<?php
// Native helper: only the isolated runner invokes this via stdin, never an HTTP endpoint.
require dirname(__DIR__,2).'/integration/common.php';
try {
 $i=json_decode(stream_get_contents(STDIN),true,32,JSON_THROW_ON_ERROR);
 if($i['op']==='hash'){echo json_encode(['hash'=>password_hash($i['password'],PASSWORD_DEFAULT)]);exit;}
 $db=integrationDb();
 if($i['op']==='issue')$out=['code'=>integrationIssueCode($db,$i['activity']??3,$i['teacher']??1)];
 elseif($i['op']==='delete'){integrationDelete($db,$i['activity'],$i['teacher']);$out=['ok'=>true];}
 else throw new RuntimeException('Unknown test action',400);
 echo json_encode($out);
} catch(Throwable $e){echo json_encode(['error'=>$e->getCode()]);exit(1);}
