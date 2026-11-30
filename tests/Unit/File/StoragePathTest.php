<?php

declare(strict_types=1);

use Empathy\ELib\File\StoragePath;

describe('StoragePath', function () {
    test('nestedDir includes category and hex shards', function () {
        $dir = StoragePath::nestedDir('images', 'seed-one', 3);
        expect($dir)->toMatch('#^images/[0-9a-f]/[0-9a-f]/[0-9a-f]/$#');
        expect(StoragePath::nestedDir('images', 'seed-one', 3))->toBe($dir);
    });

    test('withDerivedPrefix applies to basename only', function () {
        expect(StoragePath::withDerivedPrefix('foo.jpg', 'mid'))->toBe('mid_foo.jpg');
        expect(StoragePath::withDerivedPrefix('images/a/b/c/foo.jpg', 'tn_'))
            ->toBe('images/a/b/c/tn_foo.jpg');
        expect(StoragePath::withDerivedPrefix('images/a/b/c/foo.jpg', 'mid'))
            ->toBe('images/a/b/c/mid_foo.jpg');
    });

    test('sanitizeCategory strips junk', function () {
        expect(StoragePath::sanitizeCategory('Products!'))->toBe('products');
        expect(StoragePath::sanitizeCategory('../etc'))->toBe('etc');
    });
});
