export async function waitForPrivateLoanImages(urls,timeout=6000){
  const unique=[...new Set(urls.filter(Boolean))];
  if(!unique.length)return;
  const end=Date.now()+timeout;
  while(Date.now()<end){
    const nodes=Array.from(document.querySelectorAll('[data-private-loan-image]'));
    if(unique.every(url=>{
      const matches=nodes.filter(n=>n.dataset.privateLoanImage===url);
      return matches.length>0&&matches.every(n=>n.dataset.privateLoanState==='loaded');
    }))return;
    await new Promise(resolve=>setTimeout(resolve,100));
  }
  throw new Error('Private photos have not loaded.');
}
