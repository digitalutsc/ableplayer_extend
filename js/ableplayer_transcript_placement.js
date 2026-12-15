(function (Drupal, $, once) {

  /**
   * Formats a number of seconds as MM:SS, or HH:MM:SS from one hour up.
   *
   * Able Player's own formatSecondsAsColonTime() cannot be used here: since
   * Able Player 5 it reads the translations of a player instance, so calling
   * it on AblePlayer.prototype throws.
   *
   * @param {string|number} seconds
   *   The start time of a transcript line, in seconds.
   *
   * @return {string}
   *   The formatted time, or an empty string if the value is not a time.
   */
  function formatTimestamp(seconds) {
    var total = Math.floor(parseFloat(seconds));
    if (!isFinite(total) || total < 0) {
      return '';
    }
    var pad = function (number) {
      return String(number).padStart(2, '0');
    };
    var hours = Math.floor(total / 3600);
    var time = pad(Math.floor(total / 60) % 60) + ':' + pad(total % 60);
    return hours > 0 ? pad(hours) + ':' + time : time;
  }

  Drupal.behaviors.exampleBehavior = {

    attach: function (context, settings) {
      // load the observer only once!
      $(once('load_mutation_observer', '.title', context)).each(function () {
        var display_ableplayer_transcript = String(settings.display_ableplayer_transcript);
        var show_timestamp = String(settings.show_timestamp);

        var observer = new MutationObserver(function (mutations, observer) {

          if (display_ableplayer_transcript != "1" && show_timestamp != "1") {
            observer.disconnect();
          }
          // check if transcript toggle exists
          if (jQuery("div.able-button-handler-transcript").length) {
            // Stop observing before changing the page: the changes below must
            // not call this function again, and an error in them must not
            // leave it running on every later change of the page.
            observer.disconnect();

            // display transcript
            if (display_ableplayer_transcript == "1") {
              var toggle = jQuery("div.able-button-handler-transcript");
              if (toggle.hasClass('buttonOff')) {
                toggle.click();
              }

              // adjust the width of the transcript div
              var width = $(".able-player").first().width();
              $(".able-transcript-area").first().css('width', width);
            }

            // if user wants to display timestamp, insert timestamps
            if (show_timestamp == "1") {
              $(once('ableplayer_extend_timestamp', '.able-transcript-seekpoint')).each(function () {
                var time = formatTimestamp($(this).attr("data-start"));
                if (time !== '') {
                  $(this).prepend($('<i></i>').text('[' + time + ']'), '  &nbsp;&nbsp;');
                }
              });
            }
          }
        });

        // Start observing
        observer.observe(document.body, {
          childList: true,
          subtree: true
        });
      })

    }
  };

})(Drupal, jQuery, once);