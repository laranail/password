<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| The docs are a deliverable, and they drift silently
|--------------------------------------------------------------------------
|
| A page nobody linked is a page nobody reads, and a link to a page that was renamed is a
| 404 on a published site. Neither shows up in a code review of the change that caused it,
| because the two halves live in different files.
|
| Asserted in both directions: every page under docs/ is listed in the README index, and
| every docs link in that index resolves to a real page.
|
*/

it('conforms to the docs authoring standard', function (): void {
    // 20 pages. The floor is what makes this a guard rather than a glob that stopped
    // matching: a broken search reports a clean tree, and every other assertion in the
    // standard would then pass having inspected nothing. Raise it deliberately.
    $this->assertDocsConformToStandard(dirname(__DIR__, 2), minimumPages: 22);
});
