(function () {
  var s = document.currentScript;
  var token = s.getAttribute('data-token');
  var base = s.getAttribute('data-base') || '';
  var btn = document.createElement('button');
  btn.textContent = '💬 Chat with us';
  btn.style.cssText = 'position:fixed;right:18px;bottom:18px;z-index:99999;background:#2563eb;color:#fff;border:0;padding:13px 20px;border-radius:99px;cursor:pointer;font:600 15px system-ui;box-shadow:0 6px 24px rgba(0,0,0,.25)';
  var frame = document.createElement('iframe');
  frame.src = base + '/widget?token=' + encodeURIComponent(token);
  frame.title = 'Support chat';
  frame.style.cssText = 'position:fixed;right:18px;bottom:76px;z-index:99999;width:min(380px,92vw);height:min(560px,78vh);border:0;border-radius:16px;box-shadow:0 12px 40px rgba(0,0,0,.3);display:none;background:#fff';
  btn.onclick = function () { frame.style.display = frame.style.display === 'none' ? 'block' : 'none'; };
  document.body.appendChild(frame);
  document.body.appendChild(btn);
})();
