console.log('MBP barcode print initialized');

function mbpBarcodeHandleScan(code){
  fetch(mbp_barcode.rest_url + encodeURIComponent(code))
    .then(function(res){return res.json();})
    .then(function(data){
      if(data && !data.code){
        mbpBarcodeRender(data);
      }else{
        console.error(data);
      }
    })
    .catch(function(err){console.error(err);});
}

function mbpBarcodeRender(data){
  var barcodes = (data.upcs || []).map(function(upc){
    return '<svg class="mbp-barcode" data-code="'+upc+'"></svg>';
  }).join('');
  var html = mbp_barcode.template
    .replace(/\[product_title\]/g, data.title)
    .replace(/\[sku\]/g, data.sku || '')
    .replace(/\[barcodes\]/g, barcodes);
  var w = window.open('', 'print', 'height=600,width=400');
  w.document.write('<html><head><script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.5/dist/JsBarcode.all.min.js"><\/script></head><body>'+html+'</body></html>');
  w.document.close();
  w.onload = function(){
    var svgs = w.document.querySelectorAll('.mbp-barcode');
    svgs.forEach(function(svg){
      w.JsBarcode(svg, svg.getAttribute('data-code'), {format:'CODE128', displayValue:true});
    });
    w.print();
    w.close();
  };
}

document.addEventListener('mbp_barcode_scanned', function(e){
  mbpBarcodeHandleScan(e.detail.code);
});
