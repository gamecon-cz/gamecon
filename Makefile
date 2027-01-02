.PHONY: init start-docker-foreground run cache bash phpstan ecs rector check-dockerignore check-vendor-matches-lock check-ui-bundles fix static deps ui-deps ci tests tests-be test-ui test-security-brief migrations-run migrations-diff test-e2e

MAKEFLAGS += --no-print-directory # to disable "make: Entering directory ..." messages

init:
	which docker > /dev/null || (echo "Please install docker binary" && exit 1)
	./bin/install-git-hooks.sh
	# /bin/sh is dash on Debian and Ubuntu, where "&>" backgrounds the command instead of silencing it
	if command -v direnv > /dev/null 2>&1; then \
		[ -f .envrc ] || cp .envrc.dist .envrc; \
		direnv allow; \
	fi
	docker compose up -d
	./bin-docker/composer install
	# install ui deps before building — restores a wiped/incomplete ui/node_modules
	# (e.g. after a hard reset mid-install), otherwise the build fails with "tsc: not found"
	./bin-docker/yarn install --frozen-lockfile
	./bin-docker/yarn build
	@make cache
	@echo 'Gamecon initialized ✅'

run: init
	@PORT=$$(docker compose port web 80 2>/dev/null | cut -d: -f2); \
	echo "App runs on http://localhost:$${PORT} http://localhost:$${PORT}/admin"

cache:
	docker compose run --rm --user=root --entrypoint=sh web -c 'find cache -mindepth 2 -maxdepth 2 ! -name ".htaccess" -exec rm -fr {} +'
	docker compose run --rm --user=root --entrypoint=sh web -c 'rm -fr cache/public/program cache/private/program'
	docker compose run --rm --user=root --entrypoint=sh web -c 'find symfony/var -mindepth 1 -maxdepth 1 ! -name ".htaccess" -exec rm -fr {} +'
	mkdir -p symfony/var/log
	touch symfony/var/log/test.log
	touch symfony/var/log/dev.log
	chmod -R 0777 symfony/var
	./bin-docker/php ./bin/console cache:clear --no-optional-warmers

bash:
	./bin-docker/docker-bash

deps:
	which docker > /dev/null || (echo "Please install docker binary" && exit 1)
	docker compose up -d
	./bin-docker/composer install
	@make ui-deps
	./bin-docker/php ./bin/console cache:clear --no-optional-warmers
# --no-debug: tests boot Kernel('test', false), whose container is never revalidated; a debug clear leaves it behind
# whenever it had to recompile the stale debug container itself.
	./bin-docker/php ./bin/console cache:clear --env=test --no-debug --no-optional-warmers

ui-deps:
	./bin-docker/yarn install --frozen-lockfile

# check-vendor-matches-lock first: `deps` runs composer install, which makes vendor/ match the lock and hides the difference.
ci: check-vendor-matches-lock deps rector ecs phpstan check-dockerignore check-ui-bundles tests

tests: tests-be test-ui test-security-brief

tests-be:
	./bin-docker/docker-bash bin/phpunit.sh

test-ui:
	./bin-docker/yarn test

test-security-brief:
	./bin-docker/docker-bash bin/test-security-brief.sh

# testy v prohlížeči, viz tests/e2e/README.md
test-e2e: export E2E_UID = $(shell id -u)
test-e2e: export E2E_GID = $(shell id -g)
test-e2e:
	docker compose --profile e2e build --quiet e2e
	status=0; \
	{ docker compose --profile e2e up --detach --wait --force-recreate web-e2e \
		&& docker compose --profile e2e exec -T --user www-data web-e2e php /var/www/html/gamecon/tests/e2e/priprav-db.php \
		&& docker compose --profile e2e run --rm -T e2e npx playwright test -c testy/playwright.config.mjs; } || status=$$?; \
	docker compose --profile e2e rm --stop --force web-e2e sql.e2e mailhog.e2e; \
	exit $$status

phpstan:
	./bin-docker/docker-bash bin/phpstan.sh

ecs:
	./bin-docker/docker-bash bin/ecs.sh

rector:
	./bin-docker/php vendor/bin/rector process --config rector-ci.php --dry-run

check-dockerignore:
	./bin-docker/php bin/check-dockerignore-dev-vendor.php

check-vendor-matches-lock:
	./bin-docker/php bin/check-vendor-matches-lock.php

UI_BUNDLES_CHECK_DIR := node_modules/.cache/bundles-check

# The built UI is committed and deploy does not build it, so build it elsewhere and fail on any difference.
# One build is compared with both copies: build:web and build:admin differ only in outDir.
check-ui-bundles:
	rm -rf ui/$(UI_BUNDLES_CHECK_DIR)
	./bin-docker/yarn build:web --outDir $(UI_BUNDLES_CHECK_DIR)
	@failed=0; \
	for committed in admin/files/ui web/soubory/ui; do \
		diff -rq -x '*.map' ui/$(UI_BUNDLES_CHECK_DIR) $$committed || { echo "  ^ compared with $$committed"; failed=1; }; \
	done; \
	[ $$failed -eq 0 ] || { \
		echo 'The UI built from ui/src differs from the committed bundles (a Node or dependency change alone can cause it). Run ./bin-docker/yarn build and commit admin/files/ui and web/soubory/ui.'; \
		exit 1; \
	}

fix:
	./bin-docker/php vendor/bin/rector process --config rector-ci.php
	./bin-docker/docker-bash bin/ecs.sh --fix

static: fix phpstan

migrations-run:
	./bin-docker/php ./bin/console migrations:continue
	# invalidate Doctrine caches so the app picks up the migrated schema
	# (app:cache:doctrine:invalidate never existed — was a dangling reference)
	./bin-docker/php ./bin/console doctrine:cache:clear-metadata
	./bin-docker/php ./bin/console doctrine:cache:clear-result

migrations-diff:
	./bin-docker/php ./bin/console --env=test migrations:continue
	./bin-docker/php ./bin/console --env=test migrations:create structures rename-me
	@find ./symfony/migrations/structures -type f -name '*-rename-me.sql' -empty -exec echo NO CHANGES, removing empty {} \;
	@find ./symfony/migrations/structures -type f -name '*-rename-me.sql' -empty -exec rm {} \;
