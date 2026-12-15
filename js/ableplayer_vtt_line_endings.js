/**
 * @file
 * Lets Able Player read transcripts that use CR-only line endings.
 *
 * Able Player splits a WebVTT file into cues on blank lines, but only
 * recognises LF and CRLF line endings there. A file saved with CR-only line
 * endings (old Mac format, which WebVTT allows) stays in one piece, exceeds
 * the 1000 character limit Able Player sets per cue, and is rejected with
 * "Failed to load captions track", which leaves the transcript empty.
 *
 * This wraps AblePlayer.prototype.loadTextObject(): the file is fetched here,
 * its line endings are converted to LF and a leading byte order mark is
 * removed, and the result is handed to the original function, so Able Player
 * still sanitizes and parses the text itself. A file that already uses LF
 * passes through unchanged.
 *
 * This file is appended to the ableplayer/ableplayer library by
 * ableplayer_extend_library_info_alter(), so it runs after ableplayer.min.js
 * and before Able Player creates its players on document ready.
 */
(function (AblePlayer) {
  'use strict';

  if (!AblePlayer || typeof AblePlayer.prototype.loadTextObject !== 'function' ||
    typeof window.fetch !== 'function' || typeof window.Blob !== 'function' ||
    !window.URL || typeof window.URL.createObjectURL !== 'function') {
    return;
  }

  var loadTextObject = AblePlayer.prototype.loadTextObject;

  AblePlayer.prototype.loadTextObject = function (src) {
    var player = this;

    return window.fetch(src)
      .then(function (response) {
        if (!response.ok) {
          throw new Error('HTTP ' + response.status);
        }
        return response.text();
      })
      .then(function (text) {
        var clean = text.replace(/^﻿/, '').replace(/\r\n?/g, '\n');
        // The original function takes a URL, so pass the converted text as a
        // temporary one.
        var url = window.URL.createObjectURL(new window.Blob([clean], { type: 'text/vtt' }));
        var release = function () {
          window.URL.revokeObjectURL(url);
        };
        return loadTextObject.call(player, url).then(function (result) {
          release();
          // Able Player keeps the source of each track: give it the real one.
          result.src = src;
          return result;
        }, function (error) {
          release();
          throw error;
        });
      })
      .catch(function () {
        // Like the original function, reject with the source of the track.
        throw src;
      });
  };
})(window.AblePlayer);
