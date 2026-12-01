=== H2P Deploy ===
Keeps the How2Peptide theme (h2p-v2) in sync with a public GitHub repository.
Tools → H2P Deploy: set the repository (owner/name), then "Check for update now".
Each hour it reads deploy.json from the repo; when the "build" value changes it downloads the repo,
checks the h2p-v2 folder is complete, swaps it in, purges SiteGround's cache, loads the home page and a
peptide page, and restores the previous version automatically if either fails.
The previous version is kept in wp-content/h2pd-backup for one-click rollback.
