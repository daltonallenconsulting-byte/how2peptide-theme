# How2Peptide theme (H2P 2)

This repo holds the WordPress theme that runs [how2peptide.com](https://how2peptide.com).

- `h2p-v2/` is the built theme. The **H2P Deploy** plugin on the site installs it.
- `deploy.json` holds the build id. When it changes, the site installs the new build within an hour, or right away with Tools → H2P Deploy → Check for update now.
- `kit/` contains the build scripts and theme PHP, and `src/` the prototype the pages are generated from.
- `plugin/h2p-deploy/` is the source of the deploy plugin.

Educational reference only, not medical advice.
