<?php

declare(strict_types=1);

// Rector（コードを自動で書き換えるツール）の設定
// 使い方：
//   試し実行（差分を見るだけ）: vendor/bin/rector process --dry-run
//   本当に書き換える         : vendor/bin/rector process
// 書き換えたあとは vendor/bin/pint と vendor/bin/pest --testsuite=Unit で、整形とテストをする
// （--testsuite=Unit は CI と同じ。Feature のテストは abr-batch の MySQL と Elasticsearch を
//   起動していないと接続エラーで落ちるので、Rector が壊したのと見分けがつかなくなる）

use Rector\Config\RectorConfig;
use RectorLaravel\Set\LaravelLevelSetList;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])

    // PHP の書き換え。composer.json の "php": "^8.4.1" を読んで、PHP 8.4 までのルールを当てる
    ->withPhpSets()

    // Laravel の書き換え。Laravel 13 までのルールを当てる。ただし、モデルの $table・$timestamps などを
    // #[Table] などの属性（アトリビュート）に書き換えるルールは、まだ入れない
    // 属性にしてよくなったら、UP_TO_LARAVEL_130_WITHOUT_ATTRIBUTES を UP_TO_LARAVEL_130 にする
    // Laravel 14 に上げるときは、driftingly/rector-laravel も上げて、14 のルールがあるか確かめてから
    // ここを 14 のものに替える（今の 2.7.3 には 13 までのルールしか無い）
    ->withSets([
        LaravelLevelSetList::UP_TO_LARAVEL_130_WITHOUT_ATTRIBUTES,
    ])

    // コードの質を上げるルール。差分を見ながら 1 つずつ上げる
    // レベル 0 でも「何もしない」ではなく、それぞれ最初のルールが 1 つ効く
    // （例：型のレベル 0 で、戻り値の無いクロージャ（無名関数）に : void が付く）
    // まったく効かせたくないときは、その行を消す
    ->withTypeCoverageLevel(0)
    ->withDeadCodeLevel(0)
    ->withCodeQualityLevel(0)

    // Laravel 向けのルールのまとまり。慣れてきたら、1 つずつ true にする
    ->withPreparedSets(
        laravelCodeQuality: false,
        laravelCollection: false,
        laravelTypeDeclarations: false,
        laravelTesting: false,
    )

    // 書き換えた結果の import（use 文）を整える
    ->withImportNames(importShortClasses: false, removeUnusedImports: true);
