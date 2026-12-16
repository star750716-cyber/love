// Import from the survey page after deploying Firestore rules and obtaining approved notice/consent.
// This module is deliberately disabled until firebase-config.json is explicitly enabled.
import { initializeApp } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-app.js';
import { getAuth,signInAnonymously } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-auth.js';
import { getFirestore,doc,setDoc,serverTimestamp,Timestamp } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-firestore.js';
let ready=null,visitRecorded=false,assessment=null,consent=false,analyticsAllowed=false;const uuid=()=>crypto.randomUUID();
async function init(){if(!ready)ready=(async()=>{const r=await fetch(new URL('./firebase-config.json',import.meta.url),{cache:'no-store'});if(!r.ok)throw Error('統計設定未完成');const c=await r.json();if(!c.enabled||!c.firebase?.projectId||!c.firebase?.apiKey)throw Error('統計功能尚未啟用');const app=initializeApp(c.firebase,'wellness-telemetry');const auth=getAuth(app);const u=await signInAnonymously(auth);return {db:getFirestore(app),uid:u.user.uid};})();try{return await ready}catch(e){ready=null;throw e}}
async function event(kind,id){const {db,uid}=await init();const key=kind==='view'?uuid():id+'-'+kind;await setDoc(doc(db,'wellness_events',key),{uid,kind,assessmentId:id||'',createdAt:serverTimestamp()})}
export async function recordView({analyticsConsent=false}={}){if(analyticsConsent!==true)return {saved:false,reason:'未同意統計'};if(visitRecorded)return;visitRecorded=true;try{await event('view','')}catch(e){visitRecorded=false;console.warn('瀏覽統計未儲存',e.message)}}
export async function beginAssessment({allowStorage=false,analyticsConsent=false}={}){if(analyticsConsent!==true)return null;analyticsAllowed=true;if(assessment)return assessment.id;consent=allowStorage===true;assessment={id:uuid(),startedAt:Date.now()};try{await event('start',assessment.id)}catch(e){console.warn('開始紀錄未儲存',e.message)}return assessment.id}
export function resetAssessment(){assessment=null;consent=false;analyticsAllowed=false}
export async function finishAssessment({questions,answers,scores,total,lifeStage,version}){
 if(!analyticsAllowed||!assessment)return {saved:false,reason:'未同意統計或未開始檢測'};
 try{await event('complete',assessment.id)}catch(e){console.warn('完成統計未儲存',e.message)}
 if(!consent)return {saved:false,reason:'未同意保存'};if(!version||!Array.isArray(questions)||!answers)throw Error('缺少題庫版本或答案');
 const entries=questions.flatMap(q=>{if(!Object.prototype.hasOwnProperty.call(answers,q.id))return [];const vals=Array.isArray(answers[q.id])?answers[q.id]:[answers[q.id]];const selected=vals.map(v=>q.options.find(o=>o.val===v)?.label).filter(x=>typeof x==='string');if(selected.length!==vals.length)throw Error('答案與題庫不符：'+q.id);return [{id:String(q.id),dimension:String(q.dim||''),question:String(q.text),selected}]});
 if(!entries.length||entries.length>80)throw Error('填答筆數不符');
 const {db,uid}=await init();const startedAt=Timestamp.fromMillis(assessment.startedAt);
 await setDoc(doc(db,'wellness_responses',assessment.id),{uid,consent:true,consentVersion:'wellness-notice-v1',version:String(version),startedAt,completedAt:serverTimestamp(),lifeStage:String(lifeStage||''),scores:Object.fromEntries(Object.entries(scores||{}).filter(([,v])=>Number.isFinite(v))),total:Number.isFinite(total)?total:0,answers:entries});
 return {saved:true,id:assessment.id};
}
window.WellnessTelemetry={recordView,beginAssessment,finishAssessment,resetAssessment};
