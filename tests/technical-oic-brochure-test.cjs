const fs=require('node:fs'),vm=require('node:vm'),assert=require('node:assert/strict');
const source=fs.readFileSync(require('node:path').join(__dirname,'../oracle-fusion-technical-oic-live-demo/app.js'),'utf8');
const brochure='https://drive.google.com/file/d/1V95TWUfiMTB78rb2TVf-vTSm__Crm73d/view';
function element(value=''){return{value,handlers:{},children:[],dataset:{},addEventListener(k,fn){this.handlers[k]=fn;},setCustomValidity(){},focus(){},append(...items){this.children.push(...items)},replaceChildren(){this.children=[]},closest(){return element()},setAttribute(k,v){this[k]=v},getAttribute(k){return this[k]},removeAttribute(k){delete this[k]}};}
async function scenario({success=true,match=true,valid=true,blocked=false,intent='brochure',network=false}={}){
 const status=element(),submit=element(),form=element(),dialog=element(),button=element();
 form.id='demo-form';form.elements=Object.fromEntries(Object.entries({name:'Example Test',email:'test@example.invalid',mobile:'9876543210',countryCode:'+91',otherCountryCode:'',careerObjective:'I want to increase my salary.',website:''}).map(([k,v])=>[k,element(v)]));
 form.querySelector=s=>s.includes('status')?status:submit;form.reportValidity=()=>valid;form.reset=()=>{};form.dispatchEvent=e=>form.handlers[e.type]?.();
 dialog.showModal=()=>{};dialog.close=()=>{};button.hasAttribute=()=>intent==='brochure';
 let request,resolve,opens=0;const tab={opener:{},document:{body:{}},closed:false,location:{replace(url){tab.destination=url}},close(){this.closed=true}};
 const doc={querySelector:s=>s==='#registration'?dialog:s==='#demo-form'?form:element(),querySelectorAll:s=>s==='form'?[form]:[button],body:{classList:{add(){},remove(){}}},createElement:()=>element()};
 const context={document:doc,window:{open(){opens++;return blocked?null:tab}},location:{hostname:'example.test'},Date,URLSearchParams,crypto:{randomUUID:()=> 'test-registration'},Event:class{constructor(type){this.type=type}},AbortController,setTimeout:()=>1,clearTimeout(){},setInterval:()=>1,clearInterval(){},fetch:async(url,options)=>{request=options;return new Promise(r=>resolve=r)}};
 vm.runInNewContext(source,context);button.handlers.click();assert.equal(form.dataset.intent,intent);
 const pending=form.handlers.submit({preventDefault(){}});
 if(!valid){assert.equal(opens,0);assert.equal(request,undefined);return;}
 assert.equal(opens,intent==='brochure'?1:0);assert.equal(tab.destination,undefined,'Brochure revealed before confirmation');
 resolve({ok:!network,json:async()=>({success,registrationId:match?'test-registration':'wrong'})});await pending;
 const confirmed=success&&match&&!network;
 assert.equal(status.children.some(e=>e.href===brochure),confirmed&&intent==='brochure');
 assert.equal(tab.destination,confirmed&&intent==='brochure'&&!blocked?brochure:undefined);
 if(!confirmed&&intent==='brochure'&&!blocked)assert.equal(tab.closed,true);
 if(confirmed){await form.handlers.submit({preventDefault(){}});assert.equal(opens,intent==='brochure'?1:0,'Duplicate tab on repeated submission');}
}
(async()=>{for(const opts of [{},{valid:false},{success:false},{match:false},{network:true},{blocked:true},{intent:'demo'}])await scenario(opts);console.log('PASS: Brochure requires valid form and matching success receipt; errors close blank tab; popup blocking has confirmed fallback; demo and duplicate submits do not open extra tabs. No network requests.');})().catch(e=>{console.error(e);process.exit(1)});
