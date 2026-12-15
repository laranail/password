<?php

declare(strict_types=1);

/**
 * The release workflow is the only thing that turns a tag into a published release, and a
 * tag fires it exactly once. These two guards exist because a single refused run is
 * unrecoverable: release tags are never moved or reused, so if nothing can re-fire the
 * workflow, that version has no release for good.
 */
it('can be re-run by hand against a tag that is already pushed', function (): void {
    $workflow = file_get_contents(dirname(__DIR__, 2) . '/.github/workflows/release.yml');

    expect($workflow)->not->toBeFalse();
    $workflow = (string) $workflow;

    // A tag push is one shot. On 2026-12-14 this package's first release ran into Actions
    // locked for billing: the tag's only run was refused, and with no dispatch trigger the
    // release could never have been built by the workflow at all.
    expect($workflow)
        ->toContain('workflow_dispatch:')
        ->toContain('required: true');

    // The dispatch names a tag, and every step must read that rather than the ref it was
    // dispatched from -- which is a branch, so the release would be built from main.
    expect($workflow)
        ->toContain('TAG: ${{ inputs.tag || github.ref_name }}')
        ->toContain('ref: ${{ inputs.tag || github.ref_name }}')
        ->not->toContain('GITHUB_REF_NAME');
});

it('has a changelog section for every tag it would release', function (): void {
    $root = dirname(__DIR__, 2);
    $changelog = (string) file_get_contents($root . '/CHANGELOG.md');

    // The job exits 1 when the section is missing, so a version with no heading is a
    // release that fails rather than one that ships without notes.
    preg_match_all('/^## \[(\d+\.\d+\.\d+)\]/m', $changelog, $m);

    expect($m[1])->not->toBeEmpty();

    foreach ($m[1] as $version) {
        $body = shell_exec(sprintf(
            'awk -v ver=%s %s %s',
            escapeshellarg($version),
            escapeshellarg('$0 ~ "^## (\\\\[)?(v)?"ver"([] ]|$)" { grab = 1; next } grab && /^## / { exit } grab { print }'),
            escapeshellarg($root . '/CHANGELOG.md'),
        ));

        expect(trim((string) $body))->not->toBe('', "no release body for {$version}");
    }
});
