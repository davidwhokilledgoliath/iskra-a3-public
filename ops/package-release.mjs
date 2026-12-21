import {readdir,readFile,mkdir,copyFile} from "node:fs/promises";
import {resolve,join,relative} from "node:path";
const root=resolve(import.meta.dirname,"..");const output=resolve(root,"output/release");await mkdir(output,{recursive:true});
const files=["index.php","login.php","logout.php",".htaccess"];
async function walk(dir){for(const e of await readdir(join(root,dir),{withFileTypes:true})){const p=join(dir,e.name);if(e.isDirectory())await walk(p);else if(p.endsWith(".php")||e.name===".htaccess")files.push(p);}}
for(const dir of ["api","auth","config","coordinator","integration","teacher","volunteer"])await walk(dir);
for(const f of files){const s=await readFile(join(root,f),"utf8");if(/-----BEGIN (RSA |EC |OPENSSH )?PRIVATE KEY-----|\bsk-(proj-)?[A-Za-z0-9_-]{20,}|\bghp_[A-Za-z0-9_]{20,}/.test(s))throw Error("Credential-like content: "+f);const target=join(output,f);await mkdir(resolve(target,".."),{recursive:true});await copyFile(join(root,f),target);}
const allowed=new Set(files.map(f=>f.replaceAll("\\","/")));
async function audit(dir){for(const e of await readdir(dir,{withFileTypes:true})){const p=join(dir,e.name);if(e.isDirectory())await audit(p);else if(!allowed.has(relative(output,p).replaceAll("\\","/")))throw Error("Unexpected existing artifact file; package blocked: "+relative(output,p));}}await audit(output);
console.log(`Prepared ${files.length} allowlisted PHP/configuration files in ${relative(root,output)}. No deployment performed.`);
