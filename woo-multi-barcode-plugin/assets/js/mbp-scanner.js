// Placeholder for barcode scanning logic.
// Integrate with a JS barcode library (e.g., QuaggaJS or Html5-QRCode).
// This script initializes the scanner and populates the #mbp-scanner element with scanning UI.

console.log('MBP scanner initialized');

function mbpRenderProduct(data){
  var list = document.getElementById('mbp-product-list');
  if(!list){
    list = document.createElement('ul');
    list.id = 'mbp-product-list';
    document.getElementById('mbp-scanner').appendChild(list);
  }
  var li = document.createElement('li');
  var stockClass = data.stock < 0 ? 'mbp-stock-negative' : (data.stock <= 10 ? 'mbp-stock-low' : 'mbp-stock-ok');
  li.innerHTML = '<span class="mbp-title">' + data.title + '</span>' +
    '<span class="mbp-stock ' + stockClass + '">' + data.stock + '</span>' +
    '<span class="mbp-qty">1</span>' +
    '<button type="button" class="mbp-add">+</button>' +
    '<button type="button" class="mbp-remove">-</button>';
  list.appendChild(li);
}

function mbpHandleScan(code){
  fetch(mbp_scanner.rest_url + encodeURIComponent(code))
    .then(function(res){return res.json();})
    .then(function(data){
      if(data && !data.code){
        mbpRenderProduct(data);
      }else{
        console.error(data);
      }
    })
    .catch(function(err){console.error(err);});
}

document.addEventListener('mbp_barcode_scanned', function(e){
  mbpHandleScan(e.detail.code);
});

document.addEventListener('click', function(e){
  if(e.target.classList.contains('mbp-add')){
    var qty = e.target.closest('li').querySelector('.mbp-qty');
    qty.textContent = parseInt(qty.textContent,10) + 1;
  }
  if(e.target.classList.contains('mbp-remove')){
    var li = e.target.closest('li');
    var qty = li.querySelector('.mbp-qty');
    var newQty = parseInt(qty.textContent,10) - 1;
    if(newQty <= 0){
      li.remove();
    }else{
      qty.textContent = newQty;
    }
  }
});
