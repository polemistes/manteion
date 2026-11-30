<?php

/**
 * The screens' texts live in resources/js/lang/{en,nb}/*.json. A key that
 * exists in one language only shows its raw name in the other, so both must
 * carry the same files and the same keys.
 */

/**
 * @param  array<string, mixed>  $messages
 * @return list<string>
 */
function flattenTranslationKeys(array $messages, string $prefix = ''): array
{
    $keys = [];

    foreach ($messages as $key => $value) {
        $path = $prefix === '' ? (string) $key : $prefix.'.'.$key;
        $keys = [...$keys, ...(is_array($value) ? flattenTranslationKeys($value, $path) : [$path])];
    }

    return $keys;
}

/**
 * @return array<string, list<string>>
 */
function frontendTranslationKeys(string $locale): array
{
    $keys = [];

    foreach (glob(dirname(__DIR__, 2)."/resources/js/lang/{$locale}/*.json") as $file) {
        $keys[basename($file, '.json')] = flattenTranslationKeys(json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
    }

    ksort($keys);

    return $keys;
}

test('English and Norwegian have the same screen texts', function () {
    $english = frontendTranslationKeys('en');
    $norwegian = frontendTranslationKeys('nb');

    expect(array_keys($norwegian))->toBe(array_keys($english));

    foreach ($english as $file => $keys) {
        expect(array_values(array_diff($keys, $norwegian[$file])))->toBe([], "Missing in nb/{$file}.json");
        expect(array_values(array_diff($norwegian[$file], $keys)))->toBe([], "Missing in en/{$file}.json");
    }
});
