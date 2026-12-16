/* Same-origin adapter: add to the approved frontend only after acceptance tests. */
(() => {
 let csrfToken, assessmentId, viewSent=false, pending=null, storeAnswers=false;
 const endpoint=new URL('api.php',document.currentScript.src);
 async function post(action,payload={}) {
  if(!csrfToken){const r=await fetch(endpoint+'?action=session',{credentials:'same-origin',cache:'no-store'});if(!r.ok)throw Error('服務尚未啟用');csrfToken=(await r.json()).csrf;}
  const r=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF-Token':csrfToken},body:JSON.stringify({action,...payload})});
  const d=await r.json();if(!r.ok)throw Error(d.error||'資料儲存失敗');return d;
 }
 const source=()=>new URLSearchParams(location.search).get('source')||'direct';
 window.WellnessAPI={
  async view(analyticsConsent){if(analyticsConsent!==true||viewSent)return;await post('view',{analyticsConsent,source:source()});viewSent=true;},
  async start({analyticsConsent,saveConsent}){if(!analyticsConsent)return null;if(assessmentId)return assessmentId;if(!pending){storeAnswers=saveConsent===true;pending=post('start',{analyticsConsent,saveConsent:storeAnswers,source:source()}).then(d=>assessmentId=d.id).finally(()=>pending=null);}return pending;},
  async complete({answers,lifeStage}){if(pending)await pending;if(!assessmentId)return {saved:false};return post('complete',storeAnswers?{id:assessmentId,answers,lifeStage}:{id:assessmentId});},
  async pairCreate(pairConsent){return post('pair-create',{id:assessmentId,pairConsent});},
  async pairJoin(code,pairConsent){return post('pair-join',{id:assessmentId,code,pairConsent});},
  async pairStatus(code){return post('pair-status',{id:assessmentId,code});},
  reset(){if(pending)throw Error('請等待開始紀錄完成');assessmentId=null;storeAnswers=false;}
 };
})();
