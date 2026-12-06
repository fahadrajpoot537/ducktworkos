.PHONY: setup test lint analyse dev optimize

setup:
	composer setup

test:
	composer test

lint:
	composer lint:check

analyse:
	composer analyse

dev:
	composer dev

optimize:
	composer optimize
