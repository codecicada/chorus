---
slug: specify-bundled-registration
title: Specify who may call registerBundled()
created: 2026-11-29
source: codecicada/chorus#1 (change adopt-openspec-for-contract), RFC gap 15
---

## Why

`RegisterToolProvidersEvent::registerBundled()` is marked `@internal`, but it is a public method
on a class in `lib/Provider/`, which the `provider-contract` spec covers in full. Any app's
listener can call it. The spec says only that "Chorus MAY carry a provider ... and register it as
bundled", and is silent on another app calling it.

The risk is low. A bundled registration gives an app nothing that `register()` does not: the
app's own registration still replaces it, and since `validate-public-tool-names` a cross-app name
collision drops both tools, so being collected first no longer wins. The gap is that the contract
class exposes a method the contract does not describe.

## What

- Choose one:
  - Move bundled registration off the event: Chorus's listener hands its bundled providers to an
    internal class outside `lib/Provider/`. The public contract then has only `register()`.
  - Or keep the method and specify it: a requirement in `provider-contract` that says it is for
    Chorus only, and what happens when another app calls it.
- A `MODIFIED` delta of "Bundled providers yield to the app's own provider", and a contract
  version bump if the method is removed.
- A unit test for whichever behaviour is chosen.

## Open questions

- Is removing a public method a breaking change for the contract version, even though it was
  `@internal`?
- Should `getProviders()`, which exposes the `bundled` flag, move with it?
