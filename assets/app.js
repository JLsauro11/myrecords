'use strict';
document.addEventListener('DOMContentLoaded',()=>{
 const master=document.getElementById('select-all');
 const records=[...document.querySelectorAll('input[name="records[]"]')];
 if(master){const refresh=()=>{master.checked=records.length>0&&records.every(x=>x.checked);master.indeterminate=records.some(x=>x.checked)&&!master.checked;};master.addEventListener('change',()=>records.forEach(x=>x.checked=master.checked));records.forEach(x=>x.addEventListener('change',refresh));refresh();}
});
