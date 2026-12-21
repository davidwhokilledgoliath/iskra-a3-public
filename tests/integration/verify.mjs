import { PGlite } from "@electric-sql/pglite";
import { PGLiteSocketServer } from "@electric-sql/pglite-socket";
import { readFile, mkdir, readdir } from "node:fs/promises";
import { spawn, execFile } from "node:child_process";
import { createServer as httpsServer } from "node:https";
import { request as httpRequest } from "node:http";
import { once } from "node:events";
import { resolve, join } from "node:path";
import { pathToFileURL } from "node:url";
import { promisify } from "node:util";
import { randomUUID, generateKeyPairSync, sign } from "node:crypto";
import assert from "node:assert/strict";
import YAML from "yaml";
import Ajv2020 from "ajv/dist/2020.js";
import addFormats from "ajv-formats";
process.chdir(import.meta.dirname);
const nfRoot=process.env.NUTRIFLOW_CHECKOUT;
if(!nfRoot)throw new Error("Set NUTRIFLOW_CHECKOUT to the authorised local NutriFlow feature checkout.");
const mod=path=>import(pathToFileURL(join(nfRoot,path)).href);
const [{EducationService},{HttpIskra},{PostgresEducationRepository},{FoodLookup},{createApp},{educationDatabase,isolatedUserDatabase,teacherA,teacherB}]=await Promise.all([
 mod("apps/api/src/modules/education/service.ts"),mod("apps/api/src/modules/education/partner.ts"),mod("apps/api/src/modules/education/repository.ts"),mod("apps/api/src/integrations/food-lookup.ts"),mod("apps/api/src/app.ts"),mod("apps/api/test/education-db.ts")]);
const contract=YAML.parse(await readFile("../../docs/integration/openapi.yaml","utf8"));
assert.equal(contract.info.version,"0.4.0");assert.equal(Object.values(contract.paths).reduce((n,p)=>n+Object.keys(p).length,0),4);
assert.equal(await readFile(join(nfRoot,"docs/integration/openapi.yaml"),"utf8"),await readFile("../../docs/integration/openapi.yaml","utf8"));
const ajv=new Ajv2020({strict:false});addFormats(ajv);
const validators=Object.fromEntries(Object.keys(contract.components.schemas).map(name=>[name,ajv.compile({$ref:`#/components/schemas/${name}`,components:contract.components})]));
function validate(name,data){assert.ok(validators[name](data),`Contract ${name} failed: ${validators[name].errors?.map(e=>e.keyword+":"+e.schemaPath).join(",")}`);}
let stage="TLS and schema setup", count=0;
function pass(message){count++;console.log(`PASS ${count}: ${message}`);}
let socket,php,tls,nf;const db=new PGlite();let phpEnv;const keyA=randomUUID()+randomUUID(),keyB=randomUUID()+randomUUID();
const phpBinary=process.env.PHP_BINARY||"php";
const phpArgs=[...(process.env.PHP_TEST_EXTENSION_DIR?["-n","-d",`extension_dir=${process.env.PHP_TEST_EXTENSION_DIR}`,"-d","extension=pdo_pgsql","-d","extension=curl","-d","extension=mbstring"]:[]),"-d","display_errors=0","-d","log_errors=0"];
function fixture(input){return new Promise((ok,no)=>{const child=spawn(phpBinary,[...phpArgs,"fixture.php"],{env:phpEnv,windowsHide:true,stdio:["pipe","pipe","pipe"]});let data="";child.stdout.on("data",b=>data+=b);child.stderr.on("data",()=>{});child.on("error",no);child.on("close",()=>{try{ok(JSON.parse(data));}catch{no(Error("Native PHP fixture failed"));}});child.stdin.end(JSON.stringify(input));});}
const origin="https://127.0.0.1:55441";
const base=process.env.ISKRA_TEST_BASE_PATH||"",iskraOrigin=origin+base;
const {privateKey,publicKey}=generateKeyPairSync("ec",{namedCurve:"prime256v1"});
const encode=value=>Buffer.from(JSON.stringify(value)).toString("base64url");
function tokenFor(sub){const data=encode({alg:"ES256",typ:"JWT",kid:"isolated-local"})+"."+encode({sub,role:"authenticated",aud:"authenticated",iss:origin+"/auth/v1",iat:Math.floor(Date.now()/1000),exp:Math.floor(Date.now()/1000)+3600});return data+"."+sign("sha256",Buffer.from(data),{key:privateKey,dsaEncoding:"ieee-p1363"}).toString("base64url");}
const jwtA=tokenFor(teacherA),jwtB=tokenFor(teacherB);
async function education(path,method="GET",body,token=jwtA){const response=await fetch(origin+"/api/v1/education/"+path,{method,headers:{Authorization:`Bearer ${token}`,"Content-Type":"application/json"},...(body?{body:JSON.stringify(body)}:{})});const data=await response.json();if(!response.ok)throw Object.assign(Error(`Educational HTTP ${response.status}: ${data.code}`),{status:response.status});return data.recipe;}
const teacherPath="/teacher/teacher_cooking_activities.php?class_id=1";
function csrf(html){const value=html.match(/name="csrf_token" value="([a-f0-9]+)"/);assert.ok(value,"Expected CSRF-protected form");return value[1];}
async function postForm(path,cookie,body){return fetch(iskraOrigin+path,{method:"POST",redirect:"manual",headers:{Cookie:cookie,"Content-Type":"application/x-www-form-urlencoded"},body});}
try {
 await mkdir(".runtime",{recursive:true});
 const cert=resolve(".runtime/loopback.crt"),key=resolve(".runtime/loopback.key");
 await promisify(execFile)(process.env.OPENSSL_BINARY||"openssl",["req","-x509","-newkey","rsa:2048","-nodes","-keyout",key,"-out",cert,"-days","1","-subj","/CN=localhost","-addext","subjectAltName=DNS:localhost,IP:127.0.0.1"],{windowsHide:true});
 // This CA is trusted explicitly for the loopback test; TLS verification stays enabled.
 const ca=await readFile(cert);const {Agent,setGlobalDispatcher}=await import("undici");
 setGlobalDispatcher(new Agent({connect:{ca}}));
 phpArgs.push("-d",`curl.cainfo=${cert}`);
 await db.exec("CREATE ROLE iskra");
 const dump=(await readFile("../../schema_alwaysdata_updated.sql","utf8")).split("\n").filter(l=>!l.startsWith("\\restrict")&&!l.startsWith("\\unrestrict")).join("\n");
 await db.exec(dump);await db.exec(await readFile("../../data/migrations/0000_application_schema_compatibility.sql","utf8"));await db.exec(await readFile("../../data/migrations/0001_partner_integration.sql","utf8"));
 await db.exec(`SET search_path TO "Iskra",public; INSERT INTO users(id,name,email,password_hash,role) VALUES(1,'Fictional teacher A','teacher-a@example.invalid','not-a-login-hash','TEACHER'),(2,'Fictional teacher B','teacher-b@example.invalid','not-a-login-hash','TEACHER');INSERT INTO workshops(id,name,room,schedule_day,schedule_time,teacher_id) VALUES(1,'Cooking Class','Test kitchen','Monday','10:00',1),(2,'Cooking Class','Test kitchen','Tuesday','10:00',2);INSERT INTO cooking_activities(id,workshop_id,title,pedagogical_description,servings,recipe_title,recipe_instructions) VALUES(2,2,'Other teacher class','Ownership fixture',2,'Other recipe','Prepare safely');SELECT setval('"Iskra".cooking_activities_id_seq',2);INSERT INTO cooking_activity_ingredients(cooking_activity_id,ingredient_name,quantity,unit) VALUES(2,'cenoura',100,'g');`);
 pass("Claudia's exact structure-only schema and integration migration apply to an empty PostgreSQL engine");
 socket=new PGLiteSocketServer({db,host:"127.0.0.1",port:55439});await socket.start();nf=await educationDatabase();
 const env={SUPABASE_URL:origin,SUPABASE_PUBLISHABLE_KEY:"fixture",APP_ORIGIN:origin,EDUCATION_ISKRA_MODE:"real",ISKRA_API_ORIGIN:origin,ISKRA_API_BASE_PATH:base,ISKRA_OUTBOUND_KEY:keyA,ISKRA_INBOUND_KEY:keyB};
 const budgets=new Map();env.MEAL_DRAFT_LIMIT={limit:async({key})=>{const n=(budgets.get(key)??0)+1;budgets.set(key,n);return{success:n<=4};}};
 const repository=new PostgresEducationRepository(env,isolatedUserDatabase(nf));let lookupFailure=true;
 const lookup=new FoodLookup({search:async()=>({candidates:[],unavailable:false})});
 const service=new EducationService(env,{repository,partner:new HttpIskra(env),extractor:{extract:async()=>{throw Error("AI must not extract structured ingredients");}},lookup:{lookup:async item=>{if(lookupFailure)throw Error("Deliberate provider outage");return lookup.lookup(item);}}});
 const app=createApp(undefined,()=>service);let callbackFailure="";
 tls=httpsServer({key:await readFile(key),cert:ca},async(req,res)=>{
  if(req.url==="/auth/v1/.well-known/jwks.json"){res.setHeader("Content-Type","application/json");res.end(JSON.stringify({keys:[{...publicKey.export({format:"jwk"}),alg:"ES256",use:"sig",kid:"isolated-local"}]}));return;}
  if(req.url?.startsWith("/api/v1/education/")){const headers=new Headers();for(const[k,v]of Object.entries(req.headers))if(typeof v==="string")headers.set(k,v);const chunks=[];for await(const chunk of req)chunks.push(chunk);const response=await app.request(origin+req.url,{method:req.method,headers,...(chunks.length?{body:Buffer.concat(chunks)}:{})},env);res.writeHead(response.status,Object.fromEntries(response.headers));res.end(await response.text());return;}
  if(req.url?.startsWith("/api/integration/v1/analyses/")){
   if(callbackFailure==="http"){res.writeHead(503);res.end("{}");return;}
   if(callbackFailure==="timeout"){setTimeout(()=>{if(!res.destroyed){res.writeHead(504);res.end("{}");}},6000);return;}
   const headers=new Headers();for(const [k,v]of Object.entries(req.headers))if(typeof v==="string")headers.set(k,v);
   const result=await app.request(origin+req.url,{headers},env);res.writeHead(result.status,Object.fromEntries(result.headers));res.end(await result.text());return;
  }
  const upstream=httpRequest({host:"127.0.0.1",port:55440,path:req.url,method:req.method,headers:req.headers},out=>{res.writeHead(out.statusCode,out.headers);out.pipe(res);});upstream.on("error",()=>{if(!res.headersSent)res.writeHead(502);res.end("{}");});req.pipe(upstream);
 });tls.listen(55441,"127.0.0.1");await once(tls,"listening");
 phpEnv={...process.env,ISKRA_INTEGRATION_ENABLED:"true",ISKRA_BASE_PATH:base,ISKRA_INBOUND_KEY:keyA,ISKRA_OUTBOUND_KEY:keyB,NUTRIFLOW_API_ORIGIN:origin,NUTRIFLOW_APP_ORIGIN:origin,ISKRA_DATABASE_DSN:"pgsql:host=127.0.0.1;port=55439;dbname=template1;sslmode=disable",ISKRA_DATABASE_USER:"postgres",ISKRA_ALLOW_TEST_DATABASE:"true"};
 php=spawn(phpBinary,[...phpArgs,"-S","127.0.0.1:55440","router.php"],{env:phpEnv,windowsHide:true,stdio:["ignore","pipe","pipe"]});let ready=false;php.stderr.on("data",()=>{ready=true;});
 for(let n=0;n<40&&!ready;n++)await new Promise(r=>setTimeout(r,50));
 stage="real password authentication";const password=randomUUID();const hashed=await fixture({op:"hash",password});assert.ok(hashed.hash);await db.query('UPDATE "Iskra".users SET password_hash=$1 WHERE id=1',[hashed.hash]);
 const login=await fetch(iskraOrigin+"/login.php");let cookie=login.headers.get("set-cookie").split(";")[0];const token=csrf(await login.text());assert.ok(login.headers.get("set-cookie").includes(`path=${base}/`));assert.ok(login.headers.get("set-cookie").toLowerCase().includes("httponly"));assert.ok(cookie.startsWith(base?"ISKRA_":"PHPSESSID="));
 const denied=await postForm("/login.php",cookie,new URLSearchParams({email:"teacher-a@example.invalid",password:"wrong",csrf_token:token}));assert.equal(denied.status,200);assert.ok((await denied.text()).includes("Invalid email"));
 const signed=await postForm("/login.php",cookie,new URLSearchParams({email:"teacher-a@example.invalid",password,csrf_token:token}));assert.equal(signed.status,302);assert.equal(signed.headers.get("location"),base+"/teacher/teacher_dashboard.php");cookie=signed.headers.get("set-cookie").split(";")[0];
 pass("actual password login with CSRF and session rotation; wrong password rejected");
 const revisit=await fetch(iskraOrigin+"/login.php",{headers:{Cookie:cookie}});assert.equal(revisit.status,200);
 const signout=await fetch(iskraOrigin+"/logout.php",{headers:{Cookie:cookie}});assert.equal(signout.status,200);const logoutToken=csrf(await signout.text());
 const badLogout=await postForm("/logout.php",cookie,new URLSearchParams({csrf_token:"invalid"}));assert.equal(badLogout.status,403);
 const stillSigned=await fetch(iskraOrigin+"/teacher/teacher_dashboard.php",{headers:{Cookie:cookie},redirect:"manual"});assert.equal(stillSigned.status,200);
 pass("login revisit and GET logout preserve authentication; forged logout is rejected");

 assert.equal((await fetch(iskraOrigin+teacherPath,{redirect:"manual"})).status,303);
 assert.equal((await fetch(iskraOrigin+"/coordinator/coordinator_dashboard.php",{headers:{Cookie:cookie},redirect:"manual"})).status,403);
 assert.equal((await postForm("/auth/login_action.php","",new URLSearchParams({role:"COORDINATOR",email:"fictional@example.invalid"}))).status,303);
 pass("anonymous teacher access, wrong-role access and legacy role-only login cannot bypass authentication");
 stage="teacher creates activity";const blank=await fetch(iskraOrigin+teacherPath,{headers:{Cookie:cookie}});const formToken=csrf(await blank.text());
 const form=new URLSearchParams({class_id:"1",action:"save",csrf_token:formToken,title:"Fictional Cooking Literacy",pedagogical_description:"Explain four portions and precise metric measurements.",servings:"4",recipe_title:"Fictional classroom recipe",recipe_instructions:"Prepare safely and divide into four portions."});
 for(const [name,quantity,unit]of [["banana","100","g"],["café preto sem açúcar","200","ml"]]){form.append("ingredient_name[]",name);form.append("ingredient_quantity[]",quantity);form.append("ingredient_unit[]",unit);}
 const saved=await postForm(teacherPath,cookie,form);assert.equal(saved.status,302);const activity=(await db.query('SELECT id FROM "Iskra".cooking_activities WHERE workshop_id=1')).rows[0];assert.equal(activity.id,3);
 const sourcePage=await fetch(iskraOrigin+teacherPath,{headers:{Cookie:cookie}});const sourceHtml=await sourcePage.text();assert.ok(sourceHtml.includes("Fictional classroom recipe"));
 const issued=await postForm(teacherPath,cookie,new URLSearchParams({class_id:"1",action:"open_nutriflow",csrf_token:csrf(sourceHtml)}));assert.equal(issued.status,303);
 const launch=new URL(issued.headers.get("location"));const code=new URLSearchParams(launch.hash.slice(1)).get("activityCode");
 assert.match(code??"",/^[a-f0-9]{48}$/);assert.equal(launch.search,"");
 pass("teacher saves a new structured recipe through the actual form and receives a fragment-only NutriFlow launch link");
 const before=(await db.query('SELECT count(*)::int AS n FROM "Iskra".cooking_activity_ingredients WHERE cooking_activity_id=2')).rows[0].n;
 assert.equal((await fixture({op:"delete",activity:2,teacher:1})).error,404);assert.equal((await db.query('SELECT count(*)::int AS n FROM "Iskra".cooking_activity_ingredients WHERE cooking_activity_id=2')).rows[0].n,before);
 pass("wrong-owner activity deletion leaves all foreign ingredient rows intact");
 stage="structured context and lookup recovery";let state=await education("recipe","POST",{code,redemptionKey:randomUUID()});assert.equal(state.activity.recipe.ingredients.length,2);assert.equal(state.activity.recipe.ingredients[0].name,"banana");
 let grant=await repository.grant(teacherA,"3");
 const partner=new HttpIskra(env);const unused=await fixture({op:"issue"});const redeemKey=randomUUID();const redemption=await partner.redeem(unused.code,redeemKey);validate("Grant",{...redemption.grant,activity:{id:state.activity.id,workshopRef:state.activity.workshopRef,title:state.activity.title,task:state.activity.task,servings:state.activity.servings,version:state.activity.sourceVersion,recipe:state.activity.recipe}});
 assert.equal((await partner.redeem(unused.code,redeemKey)).grant.grantRef,redemption.grant.grantRef);await assert.rejects(partner.redeem(unused.code,randomUUID()));
 await assert.rejects(education("recipe","POST",{code:unused.code,redemptionKey:redeemKey},jwtB),{status:403});
 state=await education(`recipes/${state.id}/analyse`,"POST",{version:state.version,inputText:state.inputText,servings:state.servings,ingredients:state.activity.recipe.ingredients});assert.equal(state.failedStage,"lookup");lookupFailure=false;
 state=await education(`recipes/${state.id}/analyse`,"POST",{version:state.version,inputText:state.inputText,servings:state.servings,ingredients:state.activity.recipe.ingredients});assert.ok(state.items.every(i=>i.candidates.length),JSON.stringify(state.items.map(i=>({name:i.name,status:i.lookupStatus,note:i.note,candidates:i.candidates.length}))));
 const unauthenticated=await fetch(origin+"/api/v1/education/recipe");assert.equal(unauthenticated.status,401);
 pass("cryptographically validated local JWT, automatic structured context, idempotent redemption and owner binding; provider retry reuses ingredients without AI");
 state=await education(`recipes/${state.id}`,"PATCH",{version:state.version,servings:state.servings,items:state.items.map(i=>({id:i.id,quantity:i.quantity,unit:i.unit,selectedCandidateId:i.candidates.find(c=>c.nutrientsPer100&&c.servingBasis===(i.unit==="ml"?"100ml":"100g"))?.id??null}))});
 assert.ok(state.items.every(i=>i.selectedCandidateId));
 const personal=await nf.query("INSERT INTO meals(user_id,name,eaten_at) VALUES($1,'Unchanged personal fixture',now()) RETURNING id",[teacherA]);const personalBefore=(await nf.query("SELECT * FROM meals")).rows;
 callbackFailure="http";state=await education(`recipes/${state.id}/confirm`,"POST",{version:state.version,explicit:true});assert.equal(state.delivery,"pending_delivery");const analysisId=state.confirmed.id,submissionKey=state.submissionKey;
 callbackFailure="timeout";const started=Date.now();state=await education(`recipes/${state.id}/confirm`,"POST",{version:state.version,explicit:true});assert.equal(state.delivery,"pending_delivery");assert.ok(Date.now()-started<8000);assert.equal(state.confirmed.id,analysisId);
 callbackFailure="";state=await education(`recipes/${state.id}/confirm`,"POST",{version:state.version,explicit:true});assert.equal(state.delivery,"delivered");assert.equal(state.confirmed.id,analysisId);assert.equal(state.submissionKey,submissionKey);
 const snap=await service.partnerSnapshot(analysisId,grant.grantRef);validate("Analysis",snap);const repeated=await education(`recipes/${state.id}/confirm`,"POST",{version:state.version,explicit:true});assert.equal(repeated.confirmed.id,analysisId);
 assert.equal((await db.query('SELECT count(*)::int AS n FROM "Iskra".integration_analyses')).rows[0].n,1);
 pass("g/ml nutrition review and calculation; actual HTTPS snapshot callback survives HTTP failure and timeout, with one immutable association");
 const results=await fetch(iskraOrigin+"/teacher/teacher_class.php?class_id=1",{headers:{Cookie:cookie}});const resultsHtml=await results.text();assert.ok(resultsHtml.includes(String(state.confirmed.perServing.caloriesKcal)));
 state=await education(`recipes/${state.id}/feedback`,"POST",{});assert.equal(state.feedback.status,"pending_review");assert.equal(state.feedback.comment,null);
 const feedback=await postForm("/teacher/teacher_class.php?class_id=1",cookie,new URLSearchParams({action:"save_end_cooking_feedback",csrf_token:csrf(resultsHtml),feedback_rating:"Positive",feedback_notes:"Explained quantities and portions clearly."}));assert.equal(feedback.status,302);
 state=await education(`recipes/${state.id}/feedback`,"POST",{});assert.equal(state.feedback.status,"reviewed");assert.equal(state.feedback.comment,"Explained quantities and portions clearly.");
 const reviewResponse=await fetch(iskraOrigin+"/api/integration/v1/activities/3/review",{headers:{Authorization:`Bearer ${keyA}`,"X-Activity-Grant":grant.grantRef}});validate("Review",await reviewResponse.json());
 pass("confirmed results render in Iskra; actual pedagogical feedback form persists across PDO connections and is retrieved by NutriFlow");
 const renewal=await fixture({op:"issue"});const renewed=await education("recipe","POST",{code:renewal.code,redemptionKey:randomUUID()});assert.equal(renewed.confirmed.id,analysisId);assert.deepEqual((await nf.query("SELECT * FROM meals")).rows,personalBefore);assert.ok(personal.rows[0].id);
 pass("grant renewal preserves analysis and feedback; existing personal nutrition records remain unchanged");
 stage="negative security and contract tests";
 for(const [path,headers,status] of [["/api/integration/v1/activities/3/review",{},401],["/api/integration/v1/activities/2/review",{Authorization:`Bearer ${keyA}`,"X-Activity-Grant":grant.grantRef},403],[`/api/integration/v1/analyses/${analysisId}`,{Authorization:`Bearer ${keyA}`,"X-Activity-Grant":grant.grantRef},401]]) {const r=await fetch((path.includes("/analyses/")?origin:iskraOrigin)+path,{headers});assert.equal(r.status,status);validate("Error",await r.json());}
 const malformed=await fetch(iskraOrigin+"/api/integration/v1/activity-grants/redeem",{method:"POST",headers:{Authorization:`Bearer ${keyA}`,"Content-Type":"application/json","Idempotency-Key":randomUUID()},body:JSON.stringify({code:123})});assert.equal(malformed.status,400);validate("Error",await malformed.json());
 const large=await fetch(iskraOrigin+"/api/integration/v1/activity-grants/redeem",{method:"POST",headers:{Authorization:`Bearer ${keyA}`,"Content-Type":"application/json","Idempotency-Key":randomUUID()},body:JSON.stringify({code:"a".repeat(17000)})});assert.equal(large.status,413);
 const conflict=await fetch(iskraOrigin+"/api/integration/v1/activities/3/analysis",{method:"POST",headers:{Authorization:`Bearer ${keyA}`,"X-Activity-Grant":grant.grantRef,"Idempotency-Key":randomUUID(),"Content-Type":"application/json"},body:JSON.stringify({analysisId,analysisVersion:1,activityVersion:state.activity.sourceVersion})});assert.equal(conflict.status,409);
 pass("directional keys, scoped grants, malformed/oversized inputs and conflicting duplicates fail closed with contract-valid errors");
 const expired=await fixture({op:"issue"});await db.exec(`UPDATE "Iskra".integration_codes SET expires_at=now()-interval '1 second' WHERE redemption_key IS NULL`);await assert.rejects(partner.redeem(expired.code,randomUUID()));
 await db.exec(`UPDATE "Iskra".integration_codes SET grant_expires_at=now()-interval '1 second'`);const stale=await education(`recipes/${state.id}/feedback`,"POST",{});assert.equal(stale.feedback.freshness,"stale");assert.equal(stale.feedback.comment,"Explained quantities and portions clearly.");
 pass("expired codes/grants are refused and the last feedback remains explicitly stale");
 stage="existing native PHP tests";
 const walk=async dir=>(await Promise.all((await readdir(dir,{withFileTypes:true})).map(e=>e.isDirectory()?walk(join(dir,e.name)):e.name.endsWith(".php")?[join(dir,e.name)]:[]))).flat();
 let legacyPassed=0;for(const file of await walk(resolve("../tests"))){const {stdout}=await promisify(execFile)(phpBinary,[...phpArgs,file],{env:phpEnv,windowsHide:true});const plain=stdout.replace(/<[^>]*>/g,"");const result=plain.match(/(\d+) Passed.*?(\d+) Failed/s);assert.ok(result,`Missing test summary: ${file.split(/[\\/]/).pop()}`);assert.equal(Number(result[2]),0);legacyPassed+=Number(result[1]);}
 pass(`existing native PHP scripts: ${legacyPassed} assertions passed; database test uses only the isolated loopback engine`);
 const signedOut=await postForm("/logout.php",cookie,new URLSearchParams({csrf_token:logoutToken}));assert.equal(signedOut.status,303);
 const afterLogout=await fetch(iskraOrigin+"/teacher/teacher_dashboard.php",{headers:{Cookie:cookie},redirect:"manual"});assert.equal(afterLogout.status,303);assert.equal(afterLogout.headers.get("location"),base+"/login.php");
 pass("explicit CSRF-protected sign-out clears authentication and protects role pages");

 console.log(`LOCAL RECIPROCAL SUITE PASSED: ${count} scenario groups; 4 operations; native PHP/PDO; actual loopback HTTPS; isolated PostgreSQL engines. No production service or paid API called.`);
}catch(error){console.error("FAILED STAGE:",stage);console.error(error instanceof Error?error.message:"Unknown failure");process.exitCode=1;}
finally{php?.kill();if(tls)await new Promise(r=>tls.close(r));await socket?.stop();await db.close();await nf?.close();}
