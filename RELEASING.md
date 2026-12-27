# Releasing Chorus

A core maintainer cuts each release. Publishing a GitHub release builds the package, code-signs
it, attaches it to the release and uploads it to the
[Nextcloud App Store](https://apps.nextcloud.com/apps/chorus), through
[`.github/workflows/appstore-publish.yml`](.github/workflows/appstore-publish.yml).

## 1. Bump the version

On a branch off `main`, in one pull request titled `chore(release): X.Y.Z`:

- set `<version>` in `appinfo/info.xml`;
- in `CHANGELOG.md`, add `## X.Y.Z - YYYY-MM-DD` under `## Unreleased`, so the changes listed
  there become that version's.

A release that removes or renames a tool, or changes the provider contract, is a breaking change:
say so at the top of its changelog section.

## 2. Check the package locally (optional)

```bash
./scripts/package.sh HEAD
./scripts/smoke-package.sh build/chorus-X.Y.Z.tar.gz
docker compose -f docker-compose.package.yml down -v
```

CI runs both on every pull request.

## 3. Tag and publish

After the release pull request is merged, tag its merge commit with a signed tag and push it:

```bash
git fetch origin && git checkout --detach origin/main
git tag -s vX.Y.Z -m "Chorus X.Y.Z"
git tag -v vX.Y.Z
git push origin vX.Y.Z
```

Then publish a GitHub release from the tag, with that version's changelog section as notes:

```bash
gh release create vX.Y.Z --verify-tag --title "Chorus X.Y.Z" --notes-file <notes.md>
```

The **App Store publish** workflow then:

1. checks that the tag is `v` followed by the `<version>` in `appinfo/info.xml`, and that its commit
   is on `main`;
2. waits for a core maintainer to approve the run, on the run's page: **Review deployments**;
3. builds `chorus-X.Y.Z.tar.gz` with `scripts/package.sh`;
4. code-signs it with `scripts/sign-package.sh`, which adds `appinfo/signature.json`;
5. attaches the package to the release;
6. uploads it to the App Store.

Without the two secrets of the one-time setup, it attaches an unsigned package and skips steps 4
and 6. Once one store release is signed, every later one must be: the store refuses an unsigned
update.

To publish a release cut before the secrets existed, re-run its workflow run:

```bash
gh run list --workflow appstore-publish.yml
gh run rerun <run id>
```

## 4. Install

From the App Store: **Apps** in Nextcloud, or `occ app:install chorus`; updates come through
`occ app:update chorus` or the Apps page.

By hand, from the package attached to the release: unpack it into the server's `apps/` (or
`custom_apps/`) folder as `chorus/`, owned by the web server user, then run `occ upgrade` for an
update or `occ app:enable chorus` for a first install. Do not change files in a signed package:
Nextcloud's integrity check reports any file that differs from `appinfo/signature.json`.

## App Store one-time setup

Done once by a core maintainer; listed so it can be redone.

1. **Account** on [apps.nextcloud.com](https://apps.nextcloud.com), signed in with GitHub.
2. **Key and certificate request.** Keep the key off the repository, in a password manager:

   ```bash
   openssl req -nodes -newkey rsa:4096 -keyout chorus.key -out chorus.csr -subj "/CN=chorus"
   ```

3. **Certificate.** Open a pull request that adds `chorus/chorus.csr` to
   [nextcloud/app-certificate-requests](https://github.com/nextcloud/app-certificate-requests),
   following its template. The commit must be signed off by its author in person. Once it is
   merged, Nextcloud adds `chorus/chorus.crt` to that repository's `master`.
4. **Register the app** at <https://apps.nextcloud.com/developer/apps/new> with the certificate and
   this signature:

   ```bash
   echo -n "chorus" | openssl dgst -sha512 -sign chorus.key | openssl base64
   ```

5. **Environment.** Under *Settings → Environments*, create `appstore`. Require a review by a core
   maintainer, and under *Deployment branches and tags* allow only tags named `v*`.
6. **Secrets.** Store them in that environment, not in the repository. Pass both on standard input,
   never on the command line. The token is on
   <https://apps.nextcloud.com/account/token>:

   ```bash
   gh secret set APPSTORE_TOKEN --repo codecicada/chorus --env appstore
   gh secret set APP_PRIVATE_KEY --repo codecicada/chorus --env appstore < chorus.key
   ```

7. **Release tags.** Under *Settings → Rules → Rulesets*, add a tag ruleset for `v*` that restricts
   updates and deletions, so a published tag stays on its commit.
8. **Pinned actions.** Under *Settings → Actions → General*, require actions to be pinned to a
   full-length commit SHA.
