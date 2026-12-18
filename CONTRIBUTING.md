# Contributing

Thanks for wanting to help. Bug reports, ideas and pull requests are all welcome.

## Reporting bugs and asking for features

Open an issue using one of the templates. For bugs, the Moodle version, the plugin version and the steps to reproduce
make a big difference.

## Pull requests

1. Fork the repository and create a branch from `main`, for example `fix/leaderboard-nickname` or `feature/csv-export`.
2. Keep the change focused on one thing.
3. Follow the [Moodle coding style](https://moodledev.io/general/development/policies/codingstyle). Language strings go in
   `lang/en/format_pathway.php`, in alphabetical order.
4. Add or update PHPUnit or Behat tests for what you changed.
5. If you change `amd/src`, rebuild `amd/build` from your Moodle root with `npx grunt amd --root=course/format/pathway`.
6. Open the pull request against `main` and describe what it changes and how you tested it.

GitHub Actions runs moodle-plugin-ci on every pull request (code style, PHPDoc, Mustache, Grunt, PHPUnit and Behat on
Moodle 5.0 to 5.3). Please make sure it passes.

## Running the tests locally

From your Moodle root, after setting up PHPUnit and Behat as described on moodledev.io:

```
vendor/bin/phpunit --testsuite format_pathway_testsuite
php admin/tool/behat/cli/run.php --tags=@format_pathway
```

## License

By contributing you agree that your work is released under the GNU GPL v3 or later, like the rest of the plugin.
