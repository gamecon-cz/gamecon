(function ($) {
  $(function () {

    const intializePrezenceOmnibox = function () {
      $('.prezence .omnibox').on('autocompleteselect', function (event, ui) {
        const uid = ui.item.value
        // jméno a telefon si vyplnil účastník, proto text(), ne skládání HTML
        $(this).closest('tr').before($('<tr>').append(
          $('<td>'),
          $('<td>').text(uid),
          $('<td>').text(ui.item.data.jmenoNick || ''),
          $('<td>').text(ui.item.data.telefon || ''),
          $('<td>').append($('<input type="checkbox" checked>').attr('name', 'dorazil[' + uid + ']'))
        ))
        // vyrušení default výběru do boxu
        event.preventDefault()
        $(this).val('')
      })

      $('.formAktivita').submit(function () {
        var aktivita = $(this).closest('.blokAktivita')
        // test na vyplnění políček / potvrzení
        var policek = aktivita.find('[type=checkbox]').length
        var vybrano = aktivita.find('[type=checkbox]:checked').length
        if (vybrano < policek / 2) {
          if (!confirm('Opravdu uložit s účastí menší jak polovina?')) {
            return false
          }
        }
        // odeslání
        aktivita.find('[type=submit]').attr('disabled', true)
        aktivita.load(
          document.URL + ' .blokAktivita[data-id=' + aktivita.data('id') + '] > *',
          $(this).serializeObject(),
          function () {
            initializeOmnibox($)
            intializePrezenceOmnibox()
          },
        )
        return false
      })
    }

    intializePrezenceOmnibox()
  })
})(jQuery)
