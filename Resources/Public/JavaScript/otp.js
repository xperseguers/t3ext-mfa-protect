(function () {
  'use strict'

  document.querySelectorAll('.mfaprotect__code').forEach(function (input) {
    var form = input.form
    var submitted = false

    // Without JavaScript, the visitor simply uses the submit button
    var cover = input.closest('.mfaprotect')
    if (cover) {
      cover.classList.add('mfaprotect--enhanced')
    }

    // Bring the field back into focus after a wrong code (without scrolling the page)
    if (input.dataset.mfaprotectAutofocus === '1') {
      input.focus({preventScroll: true})
      input.select()
    }

    input.addEventListener('input', function () {
      // Accept pasted codes such as "123 456"
      input.value = input.value.replace(/\D/g, '').slice(0, 6)
      if (input.value.length === 6 && !submitted) {
        submitted = true
        input.readOnly = true
        form.requestSubmit()
      }
    })
  })
})()
