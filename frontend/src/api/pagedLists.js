// For selection workflows that need the complete set (e.g. Select All).
// Fetch bounded batches, never silently return a partial or inconsistent selection.
export async function fetchCompleteList(api, path, field, {params={},signal,limit=100}={}) {
  const rows=[], ids=new Set();
  let expected;
  for (let offset=0;;) {
    const response=await api.get(path,{params:{...params,limit,offset},signal});
    const data=response.data, batch=data?.[field];
    const total=Number(data?.total);
    if (!Array.isArray(batch)||!Number.isSafeInteger(total)||total<0||batch.length>limit) throw new Error('Invalid list response');
    if (expected===undefined) expected=total;
    if (total!==expected||offset+batch.length>expected||(!batch.length&&offset<expected)) throw new Error('List changed while loading; retry');
    for (const row of batch) {
      if (!row?.id||ids.has(row.id)) throw new Error('Duplicate or missing record in paged list; retry');
      ids.add(row.id);rows.push(row);
    }
    offset+=batch.length;
    if (offset===expected) return rows;
  }
}
