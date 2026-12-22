(function () {
  var msgs = document.getElementById('msgs');
  var form = document.getElementById('chatform');
  var input = document.getElementById('chatinput');
  var visitor = localStorage.getItem('sb_visitor') || ('v' + Math.random().toString(36).slice(2, 12));
  localStorage.setItem('sb_visitor', visitor);

  function add(text, cls, citations, messageId) {
    var div = document.createElement('div');
    div.className = 'msg ' + cls;
    div.textContent = text;
    if (citations && citations.length) {
      var c = document.createElement('div');
      c.className = 'cite';
      c.textContent = 'Source: ' + citations.join(', ');
      div.appendChild(c);
    }
    if (messageId) {
      var fb = document.createElement('div');
      fb.className = 'fb';
      [1, -1].forEach(function (r) {
        var b = document.createElement('button');
        b.type = 'button';
        b.textContent = r > 0 ? '👍' : '👎';
        b.title = r > 0 ? 'Helpful' : 'Not helpful';
        b.onclick = function () {
          fetch('/api/feedback', {method: 'POST', headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({token: window.WIDGET_TOKEN, message_id: messageId, rating: r})});
          fb.textContent = 'Thanks for feedback.';
        };
        fb.appendChild(b);
      });
      div.appendChild(fb);
    }
    msgs.appendChild(div);
    msgs.scrollTop = msgs.scrollHeight;
    return div;
  }

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    var text = input.value.trim();
    if (!text) return;
    input.value = '';
    add(text, 'visitor');
    var typing = add('Typing…', 'bot');
    fetch('/api/chat', {method: 'POST', headers: {'Content-Type': 'application/json'},
      body: JSON.stringify({token: window.WIDGET_TOKEN, visitor_id: visitor, message: text})})
      .then(function (r) { return r.json(); })
      .then(function (d) {
        typing.remove();
        if (d.error) { add('Sorry, chat is unavailable right now.', 'bot'); return; }
        add(d.answer, 'bot', d.citations, d.message_id);
      })
      .catch(function () { typing.remove(); add('Network error. Please try again.', 'bot'); });
  });
})();
