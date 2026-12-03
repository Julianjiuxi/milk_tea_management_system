function mountCenterInventory({getState, save, discard, resetDirty, refresh}) {
  let centerId=Number(new URLSearchParams(location.search).get("center_id"))||null, originals={};
  const button=document.createElement("button");
  button.id="tab-centers";button.className="stats-tab";button.type="button";
  button.dataset.maintTab="centers";button.setAttribute("role","tab");button.setAttribute("aria-controls","maintenance-centers");
  button.textContent=say("Transfer center stock","转运中心库存");
  document.querySelector(".maintenance-tabs").append(button);
  const panel=document.createElement("section");
  panel.id="maintenance-centers";panel.className="center-inventory-panel";panel.hidden=true;
  panel.setAttribute("role","tabpanel");panel.setAttribute("aria-labelledby","tab-centers");
  panel.innerHTML='<div class="center-inventory-heading"><div><h2>'+say("Transfer center inventory","转运中心原料库存")+'</h2><p class="maintenance-hint">'+say("No capacity limit. Enter the stock physically on hand; incoming goods are listed separately.","转运中心不设容量上限。填写实际在库数量，在途原料另行列出。")+'</p></div><a class="btn btn-outline btn-sm" href="admin-maintenance.html?tab=base&new_center=1">'+say("Add center","新增转运中心")+'</a></div>'+
    '<div class="center-inventory-controls"><div class="field"><label for="center-location">'+say("Transfer center","转运中心")+'</label><select id="center-location"></select></div><div class="center-inventory-badge">∞ '+say("Unlimited capacity","无容量限制")+'</div><button class="btn btn-outline btn-sm" id="center-refresh" type="button">'+say("Refresh stock","刷新库存")+'</button></div>'+
    '<p id="center-empty" class="maintenance-hint" hidden>'+say("Create a transfer center to manage its ingredient stock here.","创建转运中心后，即可在这里管理它的全部原料。")+'</p>'+
    '<form id="center-editor"><div class="center-inventory-summary"><p id="center-ingredient-count"></p><p class="maintenance-hint">'+say("Available to transfer = stock − reserve. Set both thresholds to 0 if no stock needs to be held back.","可调出量＝库存－保留量；不需要预留库存时，补货点和保留量均可填 0。")+'</p></div>'+
    '<div class="live-table-scroll"><table class="live-table center-inventory-table"><thead><tr>'+[
      say("Ingredient / unit","原料 / 单位"),say("Stock on hand","实物库存"),say("Reorder point","补货点"),say("Reserve level","保留量"),say("Incoming","在途"),say("Available to transfer","可调出量")
    ].map(label=>'<th scope="col">'+label+'</th>').join("")+'</tr></thead><tbody id="center-inventory-rows"></tbody></table></div>'+
    '<div class="maintenance-form-actions"><button class="btn btn-outline" id="center-discard" type="button">'+say("Discard changes","放弃修改")+'</button><button class="btn btn-solid" id="center-save" type="submit">'+say("Save center inventory","保存中心库存")+'</button></div></form>';
  byId("maintenance-base").after(panel);
  let page=1,sequence=0;
  const pager=mountPager(byId('center-inventory-rows').closest('.live-table-scroll'),p=>{if(discard()){resetDirty();page=p;return render();}});
  async function render() {
    const token=++sequence;
    const state=getState(),centers=state.locations.filter(l=>l.location_type==="CENTER");
    if (!centers.some(l=>Number(l.location_id)===centerId)) centerId=centers.length?Number(centers[0].location_id):null;
    byId("center-location").innerHTML=centers.map(l=>option(l.location_id,l.name)).join("");
    byId("center-location").value=centerId??"";byId("center-location").disabled=!centers.length;
    byId("center-editor").hidden=!centerId;byId("center-empty").hidden=!!centerId;
    byId("center-save").disabled=true;pager.busy(true);
    byId('center-inventory-rows').querySelectorAll('input').forEach(input=>input.disabled=true);
    if(!centerId){byId('center-inventory-rows').innerHTML='';pager.update({page:1,pages:1,total:0});pager.busy(false);return;}
    let data;
    try{data=await DataAPI.get('directory',{kind:'inventory',location_id:centerId,page});if(token!==sequence)return;}
    catch(error){if(token===sequence){byId('center-inventory-rows').innerHTML='';showError(error);}return;}
    finally{if(token===sequence)pager.busy(false);}
    page=data.pagination.page;pager.update(data.pagination);
    byId("center-ingredient-count").textContent=data.pagination.total+say(" ingredients · save changes on this page"," 种原料 · 保存本页修改");
    byId('center-save').disabled=!data.records.length;
    originals={};
    const input=(id,key,label,value)=>'<input id="center-'+key+'-'+id+'" data-key="'+key+'" type="number" min="0" max="999999999.999" step="0.001" required value="'+escapeHtml(value)+'" aria-label="'+escapeHtml(label)+'">';
    byId("center-inventory-rows").innerHTML=data.records.map(inv=>{
      const i={id:Number(inv.ingredient_id),name:inv.name,unit:inv.unit};
      const expected={on_hand:inv?.on_hand??"0.000",reorder_point:inv?.reorder_point??"0.000",reserve_level:inv?.reserve_level??"0.000"};
      originals[i.id]=expected;
      return '<tr data-ingredient="'+i.id+'"><th scope="row">'+escapeHtml(i.name)+'<span class="center-unit">'+escapeHtml(i.unit)+'</span></th><td>'+input(i.id,"on_hand",i.name+say(" stock"," 实物库存"),expected.on_hand)+'</td><td>'+input(i.id,"reorder_point",i.name+say(" reorder point"," 补货点"),expected.reorder_point)+'</td><td>'+input(i.id,"reserve_level",i.name+say(" reserve level"," 保留量"),expected.reserve_level)+'</td><td>'+escapeHtml(inv?.in_transit??"0.000")+'</td><td class="center-available">'+Math.max(0,Number(expected.on_hand)-Number(expected.reserve_level)).toFixed(3)+'</td></tr>';
    }).join("")||'<tr><td colspan="6">'+say("Create ingredients or import the menu first.","请先创建原料，或运行菜单初始化脚本。")+'</td></tr>';
    if(new URLSearchParams(location.search).get("tab")==="centers"&&centerId){
      const params=new URLSearchParams(location.search);params.set("center_id",centerId);history.replaceState(null,"","?"+params);
    }
  }
  byId("center-location").onchange=()=>{
    if(!discard()){byId("center-location").value=centerId??"";return;}
    resetDirty();centerId=Number(byId("center-location").value);page=1;render();
  };
  byId("center-discard").onclick=()=>{if(discard()){resetDirty();render();}};
  byId("center-refresh").onclick=async()=>{if(discard()){resetDirty();await refresh();}};
  byId("center-editor").addEventListener("input",e=>{
    const row=e.target.closest("tr[data-ingredient]");
    if(row) row.querySelector(".center-available").textContent=Math.max(0,Number(row.querySelector('[data-key="on_hand"]').value)-Number(row.querySelector('[data-key="reserve_level"]').value)).toFixed(3);
  });
  byId("center-editor").onsubmit=e=>{
    e.preventDefault();
    const items=[...byId("center-inventory-rows").querySelectorAll("tr[data-ingredient]")].map(row=>{
      const id=Number(row.dataset.ingredient),item={ingredient_id:id,expected:originals[id]};
      row.querySelectorAll("input[data-key]").forEach(input=>item[input.dataset.key]=input.value);
      return item;
    });
    save(e.currentTarget,{kind:"center_inventory",location_id:centerId,items},null,
      result=>say("Center inventory saved. Updated ingredients: ","中心库存已保存，本次更新原料数：")+result.updated);
  };
  return {render,selectedId:()=>centerId,select(id){centerId=Number(id);}};
}
