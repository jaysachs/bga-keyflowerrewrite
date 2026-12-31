
#
ROOT=$(HOME)/projects/bga
GAME=keyflowerrewrite
SFTP=sftp://vagabond:@sftp.studio.boardgamearena.com

#STATS=modules/php/Stats.php
#GENSTATS=$(ROOT)/bgautil/genstats/genstats.php
WORK=work
PHPSTAN_STUBS=$(WORK)/module/table/table.game.php
JS=modules/js/Game.js
PHPSTAN_LEVEL=10

.PHONY: build test phpstan deploy clean ts-test php-test pull-boilerplate

build: $(JS) $(STATS)

$(JS): src/*.ts src/**/*.ts tsconfig.json bga-framework.d.ts
	NO_COLOR=true npm run build:ts

#$(STATS): $(GENSTATS) stats.json Makefile
#	php $(GENSTATS) $(GAME)  > $(STATS)

$(WORK):
	mkdir $(WORK)

$(PHPSTAN_STUBS): $(WORK) _ide_helper.php Makefile
	mkdir -p $(WORK)/module/table
	perl -p -e 's/  exit/\/\/ exit/;' _ide_helper.php > $(PHPSTAN_STUBS)

ts-test: build
	npm run test

php-test:
	phpunit --bootstrap tests/autoload.php tests/php --testdox --display-warnings

test: ts-test php-test

phpstan: build $(PHPSTAN_STUBS)
	phpstan --autoload-file=$(PHPSTAN_STUBS) --level=$(PHPSTAN_LEVEL) --memory-limit=1G analyse modules/php modules/php/Model tests/php

deploy: test phpstan
	lftp -e 'cd $(GAME); mirror -e -R --exclude .vscode/ --exclude .git/ --exclude work/ --exclude local/ --exclude backup/ --exclude bga-framework.d.ts --exclude node_modules/ --exclude _ide_helper.php; exit' $(SFTP)

clean:
	rm -rf $(WORK) $(JS) $(STATS)

pull-boilerplate:
	lftp -e 'cd $(GAME); set xfer:clobber true; get _ide_helper.php; get bga-framework.d.ts; exit' $(SFTP)
