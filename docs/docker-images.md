# Docker images

Every Docker environment of gamecon starts from an image published on Docker Hub as `gameconcz/gamecon`. They are built
from `.docker/Dockerfile` by `.docker/docker-build.sh`.

| Image | What it is | Used by |
|---|---|---|
| `gameconcz/gamecon:8.3` | PHP 8.3, Apache, the extensions and the development tools (xdebug, git, Node, ...) | `docker-compose.yml`, CI, the build stage of `Dockerfile.preview` |
| `gameconcz/gamecon:8.3-runtime` | the same without the development tools | the final stage of `Dockerfile.preview`, `Dockerfile.archive` |
| `gameconcz/gamecon:8.2` | the recipe of `8.3` on PHP 8.2 | previews of branches that still say `FROM gameconcz/gamecon:8.2` |
| `gameconcz/gamecon:8.2-runtime` | the same without the development tools | nothing, it is built together with `8.2` |

## When to rebuild

- `.docker/Dockerfile` changed (extensions, system tools, Node).
- The environments should move to a newer release of the official `php:<version>-apache` image. Build only after that
  tag exists on Docker Hub.

## How to rebuild

1. Build without publishing, under a name nobody else pulls:

   ```bash
   GAMECON_IMAGE_REPOSITORY=gamecon-local-test GAMECON_IMAGE_OUTPUT=--load .docker/docker-build.sh 8.3 8.2
   ```

   Check that `docker run --rm --entrypoint php gamecon-local-test:8.3 -v` (and `8.2`) shows the expected release. To run
   the checks on it, point the `web` service at it in the git-ignored `docker-compose.override.yml`
   (`image: gamecon-local-test:8.3`, `pull_policy: never`) and run `make check-ui-bundles` (the Node of the image can move)
   and `make tests-be`.

2. Publish the images that passed. This overwrites the public tags, so it needs push rights to the `gameconcz`
   organisation:

   ```bash
   for tag in 8.3 8.3-runtime 8.2 8.2-runtime; do
       docker tag gamecon-local-test:$tag gameconcz/gamecon:$tag
       docker push gameconcz/gamecon:$tag
   done
   ```

   (`.docker/docker-build.sh 8.3 8.2` without the two variables builds and pushes in one go, when there is nothing to
   check first.)

3. Deploy the previews and the archives from 2026 on again. They are built at deploy time, so they use a rebuilt base
   image once their branch is deployed again (`gh workflow run deploy-year-archive.yml --ref main -f branch=archive/2026`
   for an archive; the older ones build on [the archive bases](#the-archive-bases)).

   The admin page Previews (`/admin/web/previews`) lists the previews. The slug in a preview's address is its branch name
   lowercased, transliterated and cut to 30 characters, so match each one to its branch and run, for every preview that is
   still needed:

   ```bash
   gh workflow run deploy-preview.yml --ref main -f branch=<branch>
   ```

   A preview whose pull request is merged or whose branch is deleted is a leftover; remove it rather than building it
   again: `gh workflow run teardown-preview.yml --ref main -f branch=<branch>`.

   The server runs deploys one at a time, and a queued one gives up after 30 minutes, so queue about five at a time and
   look at `gh run list --workflow <file>` for failures before the next batch. A failed run is queued again the same way.

4. Tell the developers to run `docker compose pull`: the tags moved.

## The archive bases

The year archives of 1998-2025 do not build on `gameconcz/gamecon`, and nothing is published by hand for them.
`deploy-year-archive.yml` builds their base from `.docker/archive/Dockerfile` in every deploy and pushes it to
`ghcr.io/gamecon-cz/gamecon:archive-base-<era>`:

| Era | Years | What it is |
|---|---|---|
| `static` | 1998-2011 | Apache without PHP; PHP files are refused, not sent as text |
| `5.6` | 2012-2016 | Apache with PHP 5.6 from packages.sury.org |
| `7.3` | 2017-2021 | the same with PHP 7.3 |
| `8.2` | 2022-2025 | the same with PHP 8.2 and the extensions of `gameconcz/gamecon:8.2` |

php.net no longer patches these PHP versions (8.2 from 2027), the official `php:<version>-apache` images stopped with
them, and packages.sury.org keeps backporting security fixes. The deploy takes Sury's newest build of the minor, so an
archive gets a new build by being deployed again:

```bash
gh workflow run deploy-year-archive.yml --ref main -f branch=archive/2015
```

The daily PHP check of the server (`php-versions` in gamecon-cz/ansible) opens an issue when an archive is behind Sury.
The server runs deploys one at a time, and a queued one gives up after 30 minutes, so queue about five at a time and look
at `gh run list --workflow deploy-year-archive.yml` for failures before the next batch.

To try a change of the base, build it and an archive on it locally and compare that archive with the deployed one
against a copy of the year's database, its admin and a `POST` of the login form included: a GET of the home page does
not boot the Symfony kernel.

```bash
docker build -t gamecon-local-test:archive-base-7.3 --build-arg PHP_MINOR=7.3 .docker/archive
```
