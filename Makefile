COMPOSE = docker compose --env-file dev/.env -f dev/compose.yaml
APP = $(COMPOSE) exec -T app
PLUGIN = custom/plugins/StPiBazarakiIntegration
TOOLS = $(PLUGIN)/dev/tools/vendor/bin
SHOPWARE_CLI = $(PLUGIN)/dev/bin/shopware-cli
.PHONY: setup start stop workers install build lint test test-unit test-integration test-queue test-queue-coverage test-integration-coverage test-storage-coverage test-variants-coverage test-merchant-feed-coverage test-field-acl test-storage test-e2e test-premium-admin test-editors-acl test-onboarding test-storefront test-security test-feed test-taxonomy test-listings test-pricing test-media test-iap test-live validate screenshots package
setup:
	sh scripts/setup.sh
start:
	$(COMPOSE) up -d app
stop:
	$(COMPOSE) --profile workers --profile browser stop
workers:
	$(COMPOSE) --profile workers up -d worker scheduler
install:
	$(APP) /usr/local/bin/php bin/console plugin:refresh
	$(APP) /usr/local/bin/php bin/console plugin:install --activate StPiBazarakiIntegration
	$(APP) /usr/local/bin/php bin/console database:migrate --all StPiBazarakiIntegration
build:
	$(APP) /bin/sh $(PLUGIN)/scripts/build-admin.sh
	$(APP) /usr/local/bin/php bin/console assets:install
lint:
	$(APP) /usr/local/bin/php $(TOOLS)/php-cs-fixer fix --config=$(PLUGIN)/.php-cs-fixer.dist.php --allow-risky=yes --dry-run --diff
	$(APP) /usr/local/bin/php $(TOOLS)/phpstan analyse -c $(PLUGIN)/phpstan.neon --memory-limit=512M
	$(APP) /usr/local/bin/npm --prefix $(PLUGIN) run lint
	python3 scripts/check-snippets.py
test: test-unit test-storage test-e2e test-storefront
test-unit:
	$(APP) /usr/local/bin/php $(TOOLS)/phpunit -c $(PLUGIN)/phpunit.xml
test-integration:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 app /usr/local/bin/php -d variables_order=EGPCS $(PLUGIN)/tests/Integration/smoke.php
test-integration-coverage:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e XDEBUG_MODE=coverage app /usr/local/bin/php -d zend_extension=xdebug $(PLUGIN)/tests/Integration/coverage.php
test-variants-coverage:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e XDEBUG_MODE=coverage app /usr/local/bin/php -d zend_extension=xdebug $(PLUGIN)/tests/Integration/coverage.php variants-pricing
test-merchant-feed-coverage:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e XDEBUG_MODE=coverage app /usr/local/bin/php -d zend_extension=xdebug $(PLUGIN)/tests/Integration/coverage.php merchant-feed
test-field-acl:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 app /usr/local/bin/php $(PLUGIN)/tests/Integration/field-acl.php
test-storage-coverage:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e XDEBUG_MODE=coverage app /usr/local/bin/php -d zend_extension=xdebug $(PLUGIN)/tests/Integration/coverage.php storage
test-storage: test-integration
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 app /usr/local/bin/php $(PLUGIN)/tests/Integration/storage.php
test-queue-coverage:
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e XDEBUG_MODE=coverage -e 'MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=false&queue_name=stpi_bazaraki_test' app php -d zend_extension=xdebug $(PLUGIN)/tests/Integration/coverage.php queue-reliability
test-queue: test-integration
	BAZARAKI_TEST_INSTALLATION=1 sh scripts/test-native-queue.sh
test-e2e: test-integration
	BAZARAKI_TEST_INSTALLATION=1 sh scripts/test-admin-browser.sh
test-premium-admin:
	BAZARAKI_TEST_INSTALLATION=1 sh scripts/test-premium-admin-browser.sh
test-editors-acl: test-integration
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 app /usr/local/bin/php $(PLUGIN)/tests/Integration/browser-users.php
	$(COMPOSE) --profile browser run --rm -e BAZARAKI_TEST_INSTALLATION=1 browser tests/e2e/editors-acl.cjs
test-onboarding: test-e2e
test-storefront: test-integration
	$(COMPOSE) exec -T -e BAZARAKI_TEST_INSTALLATION=1 app /usr/local/bin/php $(PLUGIN)/tests/Integration/browser-users.php
	@set -eu; \
	trap '$(APP) /usr/local/bin/php bin/console plugin:activate StPiBazarakiIntegration >/dev/null; $(APP) /usr/local/bin/php bin/console cache:clear >/dev/null' EXIT HUP INT TERM; \
	$(APP) /usr/local/bin/php bin/console plugin:deactivate StPiBazarakiIntegration; \
	$(APP) /usr/local/bin/php bin/console cache:clear; \
	$(COMPOSE) --profile browser run --rm -e BAZARAKI_STOREFRONT_MODE=inactive browser tests/e2e/storefront.cjs; \
	$(APP) /usr/local/bin/php bin/console plugin:activate StPiBazarakiIntegration; \
	$(APP) /usr/local/bin/php bin/console cache:clear; \
	$(COMPOSE) --profile browser run --rm -e BAZARAKI_STOREFRONT_MODE=active browser tests/e2e/storefront.cjs; \
	trap - EXIT HUP INT TERM
test-security test-feed test-taxonomy test-listings test-pricing test-media test-iap: test-unit

test-live:
	python3 scripts/live-prerequisites.py
validate:
	$(APP) /usr/local/bin/composer validate --no-check-publish $(PLUGIN)/composer.json
	$(COMPOSE) exec -T -e SHOPWARE_CLI_STORE_COMPLIANCE=1 app $(SHOPWARE_CLI) extension validate $(PLUGIN)
screenshots: test-e2e
package:
	python3 scripts/package.py
