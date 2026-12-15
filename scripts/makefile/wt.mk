# Drupal 11 and 12 next to the main site, one git worktree each (wt/d11,
# wt/d12), served by the FreeUnit of the php container. Opt-in.
# See README "Drupal 11 and 12 worktrees".

.PHONY: wt-check wt-add wt-si wt-drush wt-rm

WT_PHP_11 := 8.4
WT_PHP_12 := 8.5
N = d$(V)
WT_PHPV = $(WT_PHP_$(V))
WT_PHPXY = $(subst .,,$(WT_PHPV))
# The extra PHP versions have no project php.ini: do not stop on the 128M CLI default.
WT_PHPBIN = php$(WT_PHPXY) -d memory_limit=-1
# vendor/bin/drush is a shell proxy: PHP prints it and exits 0. Run drush.php.
WT_DRUSH = $(WT_PHPBIN) vendor/drush/drush/drush.php
BRANCH ?= $(N)
BASE ?= HEAD

wt-exec = docker compose --env-file .env exec -T --user $(CUID):$(CGID) -w /var/www/html/wt/$(N) php $(1)

wt-check:
	@[ -n "$(WT_PHPV)" ] || { echo "Set V=11 or V=12"; exit 1; }
	@$(call php-0, apk info -e freeunit-php$(WT_PHPXY) php$(WT_PHPXY)) >/dev/null || { \
		echo "No PHP $(WT_PHPV) in the php container. Add freeunit-php$(WT_PHPXY) and the"; \
		echo "php$(WT_PHPXY)-* extensions to ADDITIONAL_PHP_PACKAGES in .env (see README),"; \
		echo "then run make provision."; exit 1; }

## Add or update a Drupal worktree: make wt-add V=12 [BRANCH=d12] [BASE=HEAD]
wt-add: wt-check
	@new=; \
	if [ ! -d wt/$(N) ]; then \
		if git show-ref -q --verify 'refs/heads/$(BRANCH)'; then \
			git worktree add wt/$(N) '$(BRANCH)'; \
		else \
			git worktree add -b '$(BRANCH)' wt/$(N) '$(BASE)' && new=1; \
		fi || exit 1; \
	fi; \
	if [ -n "$$new" ]; then \
		echo "New branch $(BRANCH): edit wt/$(N)/composer.json for Drupal $(V), then run make wt-add V=$(V) again."; \
		exit 0; \
	fi; \
	$(call wt-exec, $(WT_PHPBIN) /usr/bin/composer install --no-interaction --prefer-dist -o) && \
	$(MAKE) -s reload

## Install Drupal in a worktree (own sqlite DB in wt/dXX/.cache): make wt-si V=12 [PROFILE=standard]
wt-si: wt-check
	$(call wt-exec, mkdir -p .cache web/sites/default/files)
	$(call wt-exec, $(WT_DRUSH) si $(or $(PROFILE),standard) --db-url=sqlite://./../.cache/db.sqlite --account-name="$(ADMIN_NAME)" --account-mail="$(ADMIN_MAIL)" --site-name="$(SITE_NAME) $(N)" -y)

## Run drush in a worktree with its PHP: make wt-drush V=12 ARGS="status"
wt-drush: wt-check
	$(call wt-exec, $(WT_DRUSH) $(ARGS))

## Remove a Drupal worktree (keeps the branch): make wt-rm V=12 [FORCE=1]
wt-rm:
	@[ -n "$(WT_PHPV)" ] || { echo "Set V=11 or V=12"; exit 1; }
	@# Drupal makes sites/default read-only and Unit can own files: give them back first.
	@$(call php-0, sh -c 'chown -R $(CUID):$(CGID) wt/$(N) && chmod -R u+w wt/$(N)') 2>/dev/null || true
	git worktree remove $(if $(FORCE),--force) wt/$(N)
	@$(MAKE) -s reload
