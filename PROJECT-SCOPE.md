# Project Scope and Completion Boundary

Develop and qualify a general-purpose system master volume and renderer volume architecture for moOde. The architecture defines a common integration contract for future renderers. The project delivers and qualifies that contract through the supported source and output paths below.

## Implementation and production qualification

| Area | In scope |
| --- | --- |
| Sources | MPD library and radio playback, Qobuz Connect, and external digital audio capture. The initial external implementation uses USB capture. |
| Outputs | Coordinated stereo and multichannel/multi-DAC output on the supported reference configurations. Verify that Main gain, mute and the configured ceiling cover every admitted output while preserving channel assignments and calibrated relative gain. |
| Integration guidance | Document the mandatory lifecycle and volume invariants, optional capabilities, fallback behavior and qualification expectations in enough detail for future renderer developers to integrate independently. |

Keep the initial POC limited to the supported paths. Add shared mechanisms where these paths need them to implement the common contract. Leave hypothetical renderer requirements and implementation, qualification and maintenance of additional renderers outside this project. Existing renderer behavior in legacy modes remains a regression requirement.

## Completion

1. Implement the system master and source volume architecture for the supported paths and complete production qualification on the supported stereo and multichannel/multi-DAC configurations. Exercise startup, source changes, DSP reload, recovery, independent source attenuation and legacy-mode regression using the project acceptance plans.
2. Finish the [renderer integration contract](RENDERER-INTEGRATION-CONTRACT.md) and contributor guidance so another renderer developer can use them independently.
3. After production qualification, prepare an upstream contribution with source changes, regression tests, architectural documentation and integration guidance. The completion milestone is a contribution ready for upstream review.

Any participation in later renderer integrations is discretionary architectural consultation. Future renderer development and maintenance are separate efforts.

See the [Phase 1A acceptance plan](PHASE-1A-VOLUME-DOMAINS.md) for execution and verification details.
