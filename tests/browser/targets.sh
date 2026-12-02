# Browser-test targets for this module, sourced by the shared runner
# (~/Sites/0_ss-mods-maintenance/tools/browser/run.sh); CI builds the same hosts in its browser job
# (.github/workflows/ci.yml), with the SS5 host on the security forks instead of lifted advisories.
# Plain bash assignments only. Ports are assigned in ~/Sites/0_ss-mods-maintenance/tools/browser/PORTS.md.

BROWSER_PACKAGE="restruct/silverstripe-editor-datafields"
BROWSER_TARGETS="ss5 ss6"

# Both majors are served by this branch (2.x: framework ^5 || ^6).
SS5_RECIPE="^5.4"
SS5_PHP="8.3"
SS5_PORT="8915"
SS5_SRC_REF=""

# On Silverstripe 6 the HTML editor is a separate module.
SS6_RECIPE="^6"
SS6_PHP="8.3"
SS6_PORT="8916"
SS6_SRC_REF=""
SS6_EXTRA_REQUIRE="silverstripe/htmleditor-tinymce:^1"
