// Isolated Firebase project for the management dashboard. Original pairing project is untouched.
import { initializeApp } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-app.js';
import { getAuth, signInAnonymously } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-auth.js';
import { getFirestore,doc,setDoc,updateDoc,serverTimestamp,Timestamp,writeBatch } from 'https://www.gstatic.com/firebasejs/11.6.1/firebase-firestore.js';
let ready,settings,viewPromise,assessment,completionPromise,stored=false;
const isTest=new URLSearchParams(location.search).get('test')==='1';
const uid=()=>crypto.randomUUID();
export async function availability(){
 if(!settings)settings=fetch(new URL('./firebase-config.json',import.meta.url),{cache:'no-store'}).then(r=>{if(!r.ok)throw Error('無法讀取設定');return r.json()}).catch(e=>{settings=null;throw e});
 const c=await settings;return {available:!!c.enabled&&(isTest||c.productionApproved===true),test:isTest};
}
async function init(){if(!ready)ready=(async()=>{if(!(await availability()).available)throw Error('資料收集尚未核准');const c=await settings;const app=initializeApp(c.firebase,'wellness-telemetry');const a=getAuth(app);const u=await signInAnonymously(a);return {db:getFirestore(app),uid:u.user.uid};})();try{return await ready}catch(e){ready=null;throw e}}
const eventData=(uid,kind,id)=>({uid,kind,assessmentId:id||'',createdAt:serverTimestamp(),test:isTest});
export function recordView({analyticsConsent=false}={}){if(!analyticsConsent)return Promise.resolve({saved:false});if(!viewPromise)viewPromise=(async()=>{const c=await init();await setDoc(doc(c.db,'wellness_events',uid()),eventData(c.uid,'view',''));return {saved:true}})().catch(e=>{viewPromise=null;throw e});return viewPromise}
export async function beginAssessment({analyticsConsent=false,allowStorage=false}={}){if(!analyticsConsent)return null;if(!assessment)assessment={id:uid(),startedAt:Date.now(),consent:allowStorage===true,start:null};const a=assessment;if(!a.start)a.start=(async()=>{const c=await init();await setDoc(doc(c.db,'wellness_events',a.id+'-start'),eventData(c.uid,'start',a.id));return a.id})().catch(e=>{a.start=null;throw e});return a.start}
export function resetAssessment(){assessment=null;completionPromise=null;stored=false}
export function finishAssessment({questions,answers,scores,total,lifeStage,version}){
 if(!assessment)return Promise.resolve({saved:false,reason:'未同意統計'});
 if(completionPromise)return completionPromise;
 const a=assessment;
 completionPromise=(async()=>{
  await beginAssessment({analyticsConsent:true,allowStorage:a.consent});
  const c=await init(),batch=writeBatch(c.db);batch.set(doc(c.db,'wellness_events',a.id+'-complete'),eventData(c.uid,'complete',a.id));
  if(a.consent){
   if(!version||!Array.isArray(questions)||!answers)throw Error('缺少問卷資料');
   const entries=questions.map(q=>{if(!Object.prototype.hasOwnProperty.call(answers,q.id))throw Error('未填答：'+q.id);const vals=Array.isArray(answers[q.id])?answers[q.id]:[answers[q.id]];const selected=vals.map(v=>q.options.find(o=>o.val===v)?.label);if(!selected.length||selected.some(v=>typeof v!=='string'))throw Error('答案與題庫不符：'+q.id);return {id:String(q.id),dimension:String(q.dim||''),question:String(q.text),selected}});
   if(!entries.length||entries.length>80)throw Error('題數不符');
   batch.set(doc(c.db,'wellness_responses',a.id),{uid:c.uid,consent:true,consentVersion:'wellness-notice-v1',version:String(version),startedAt:Timestamp.fromMillis(a.startedAt),completedAt:serverTimestamp(),lifeStage:String(lifeStage||''),scores,total,answers:entries,test:isTest});
  }
  await batch.commit();stored=a.consent;return {saved:stored,id:a.id,completed:true};
 })().catch(e=>{completionPromise=null;throw e});return completionPromise;
}
export async function saveFeedback({question,values}){
 if(!assessment||!assessment.consent||!completionPromise)return {saved:false};
 await completionPromise;if(!stored)return {saved:false};
 const selected=question.options.filter(o=>values.includes(o.val)).map(o=>o.label);
 const c=await init();await updateDoc(doc(c.db,'wellness_responses',assessment.id),{feedback:{id:'result_feedback',dimension:'結果回饋',question:question.text,selected},feedbackAt:serverTimestamp()});return {saved:true};
}
window.WellnessTelemetry={availability,recordView,beginAssessment,finishAssessment,saveFeedback,resetAssessment};
