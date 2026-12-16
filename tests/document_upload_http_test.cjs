const fs=require('fs'),path=require('path'),net=require('net'),assert=require('assert'),{spawn}=require('child_process');
(async()=>{
const port=await new Promise(resolve=>{const s=net.createServer();s.listen(0,'127.0.0.1',()=>{const p=s.address().port;s.close(()=>resolve(p));});});
const uploadDirectory=fs.mkdtempSync(path.join(path.resolve(__dirname,'..'),'tmp','document-upload-'));
const server=spawn('php',['-d','upload_tmp_dir='+uploadDirectory,'-S','127.0.0.1:'+port,'tests/fixtures/document_upload_router.php'],{cwd:path.resolve(__dirname,'..'),env:{...process.env,DOCUMENT_UPLOAD_TEST:'1'},windowsHide:true,stdio:'ignore'});
try{
const base='http://127.0.0.1:'+port;for(let i=0;i<50;i++){try{await fetch(base);break;}catch{await new Promise(r=>setTimeout(r,100));}}
for(const type of ['health','condition']){
 for(const [name,content,expected] of [['valido.pdf','%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF',true],['vazio.pdf','',false],['imagem.png','nao e um pdf',false]]){
  const form=new FormData();form.append('documento',new Blob([content]),name);const response=await fetch(base+'/?type='+type,{method:'POST',body:form});const raw=await response.text();let result;try{result=JSON.parse(raw);}catch(error){throw new Error(raw);}assert.equal(result.success,expected);
  if(!content)assert(result.message.includes('Baixe o arquivo'));
 }
 const response=await fetch(base+'/?type='+type,{method:'POST',body:new FormData()});assert.equal((await response.json()).success,false);
}
console.log('OK: upload multipart real aceita PDF válido e rejeita arquivos ausentes, vazios e de formato inválido em condição e atestados.');
}finally{server.kill();}
})().catch(e=>{console.error(e);process.exitCode=1;});
