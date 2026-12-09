# moOde System Master

An opt-in volume and source-handover proposal for moOde. Use one master volume and mute when switching between MPD library playback or radio, Qobuz Connect and an external digital source such as a TV over USB capture. The design also targets active crossovers and systems with several DAC outputs, where the master should adjust all channels together while preserving their calibrated balance.

## Proposed design

CamillaDSP Main provides listening gain, mute and a calibrated ceiling for the admitted outputs. MPD and Qobuz keep their own source volume and startup policy. External capture can use native attenuation or a reserved CamillaDSP Aux fader where qualified. A shared admission coordinator reserves the output during handover, retires the old engine, and verifies the new route and gain policy before making it audible. The first proof of concept uses guarded restart and native ALSA playback. The mode is optional and legacy volume paths remain part of regression testing.

## Review status

The [pinned upstream baseline](https://github.com/moode-player/moode/commit/52113d32c3f9f0df04e04a6475b9f2834a0103ef) is moOde 10.3.8 development source. **Configure → Audio → System Master Volume (preview)** stages settings and checks profiles without controlling live playback. MPD fixed unity has been implemented in the offline preparer and verified with installed MPD and file-only CamillaDSP playback. See the [qualification results](PHASE-A-REVIEW.md#subsequent-phase-b-checks).

**Physical managed playback remains gated.** The intended retirement check uses a successful normal-EOF exit from the exact retiring non-wait CamillaDSP process once both fixes in [CamillaDSP #602](https://github.com/HEnquist/camilladsp/issues/602) are implemented and qualified. PCM release and downstream buffering are separate checks. The first integrated target is stereo MPD, followed by Qobuz and independently clocked USB capture.

## Reviewing the proposal

- [Renderer integration contract](RENDERER-INTEGRATION-CONTRACT.md) and [volume-domain design](PHASE-1A-VOLUME-DOMAINS.md)
- [Project scope](PROJECT-SCOPE.md) and [upstream baseline audit](UPSTREAM-10.3.8-AUDIT.md)

Compare `review/commissioning-preview` with `review/base-10.3.8` on GitHub to inspect the application and documentation commits. The base contains the exact pinned versions of the modified application files, with the upstream README and license. It is a source review excerpt. Use a full upstream checkout for application testing. The [operational layout](PHASE-1A-VOLUME-DOMAINS.md#proposed-operational-interface) is a proposal for review. The contribution will reuse existing moOde controls, renderer services and the ALSA CDSP launch path and proceed in focused upstream PRs as qualification allows.

## Attribution and license

This proposal modifies [moOde audio player](https://github.com/moode-player/moode), © 2014 Tim Curtis and contributors. moOde descends from the MPD WebUI by Andrea Coiutti and Simone De Gregori, with early contributions from RaspyFi and Volumio. The commissioning preview changes are dated 8 December 2026. The modified source is offered under the [GNU General Public License, version 3](LICENSE). See the [upstream README and warranty notice](https://github.com/moode-player/moode/blob/52113d32c3f9f0df04e04a6475b9f2834a0103ef/README.md) and [contributor credits](https://github.com/moode-player/moode/blob/52113d32c3f9f0df04e04a6475b9f2834a0103ef/www/CONTRIBS.html). Existing file-level notices and licensing terms apply.
