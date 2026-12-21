<?php

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

it('件数と 1 ページ分、次へ・最後へのリンクを表示する', function (): void {
    $res = $this->get('/es?town=上北沢&chome=3&blk=1')->assertOk()
        ->assertSee('<span class="font-mono text-lg font-semibold text-white">21</span>', false)
        ->assertSee('1–15 件目')
        ->assertSee('after=131121_0001003_001_015_', false)
        ->assertSee('last=1', false);

    expect(preg_match_all('#/rsdt/[0-9_]+/edit#', $res->getContent()))->toBe(15);
});

it('編集・削除のリンクに、今の URL を戻り先として付ける', function (): void {
    $back = route('rsdts.es', ['town' => '上北沢', 'chome' => '3', 'blk' => '1', 'after' => '131121_0001003_001_015_'], false);

    $this->get('/es?town=上北沢&chome=3&blk=1&after=131121_0001003_001_015_')->assertOk()
        ->assertSee('16–21 件目')
        ->assertSee(e(route('rsdts.edit', ['id' => '131121_0001003_001_016_', 'back' => $back])), false);
});

it('同じ条件の DB 検索へのリンクがあり、DB 検索からも戻れる', function (): void {
    $this->get('/es?town=上北沢')->assertSee('href="/?town=%E4%B8%8A%E5%8C%97%E6%B2%A2"', false);
    $this->get('/?town=上北沢')->assertSee('href="/es?town=%E4%B8%8A%E5%8C%97%E6%B2%A2"', false);
});

describe('Elasticsearch の応答がおかしいとき（偽の応答を使う）', function (): void {
    it('検索の応答を読めなければ、エラーの文を出す', function (string $body, string $reason): void {
        Http::fake(['*' => Http::response($body)]);

        $this->get('/es')->assertOk()->assertSee('Elasticsearch の応答を読めませんでした: '.$reason);
    })->with([
        'JSON でない' => ['<html>bad gateway</html>', '<html>bad gateway</html>'],
        '途中で切れた JSON' => ['{"hits"', '{"hits"'],
        '空' => ['', ''],
        'null' => ['null', 'null'],
        '文字列' => ['"ok"', '"ok"'],
        '空のオブジェクト' => ['{}', '検索結果の形が違います'],
        '件数が無い' => ['{"hits":{"hits":[]}}', '検索結果の形が違います'],
        'hits が配列でない' => ['{"hits":{"hits":1,"total":{"value":1}}}', '検索結果の形が違います'],
        'キーの無い行' => ['{"hits":{"hits":[{"_source":{}}],"total":{"value":1}}}', '検索結果の形が違います'],
    ]);

    it('件数の応答を読めなければ、エラーの文を出す', function (): void {
        Http::fake([
            '*/_search' => Http::response(['hits' => ['total' => ['value' => 1], 'hits' => [['_index' => 'x', '_source' => ['key' => EXISTING_ID]]]]]),
            '*/_count' => Http::response('{}'),
        ]);

        $this->get('/es')->assertOk()->assertSee('Elasticsearch の応答を読めませんでした: 件数がありません');
    });

    it('総数があるのに行が無くても、エラーにしない', function (string $path): void {
        Http::fake(['*' => Http::response('{"hits":{"hits":[],"total":{"value":5}}}')]);

        $this->get($path)->assertOk();
    })->with(['/es', '/es?last=1', '/es?after=999999_9999999_999_999_']);

    it('エラーの応答が途中で切れても、エラーの文を出す', function (): void {
        // 999 バイト送ると言って、途中で切る偽のサーバー。DB の接続を引き継がないように、別の PHP で動かす
        $code = <<<'PHP'
            $server = stream_socket_server('tcp://127.0.0.1:0');
            echo stream_socket_get_name($server, false), "\n";
            $conn = stream_socket_accept($server, 10);
            fread($conn, 8192);
            fwrite($conn, "HTTP/1.1 502 Bad Gateway\r\nContent-Length: 999\r\n\r\nbad");
            PHP;
        $server = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w']], $pipes);

        try {
            config(['services.elasticsearch.url' => 'http://'.trim(fgets($pipes[1]))]);
            $this->get('/es')->assertOk()->assertSee('Elasticsearch の応答を読めませんでした: 502 の応答が途中で切れました');
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    });

    it('接続できないときの文に、ES_URL のパスワードを出さない', function (): void {
        config(['services.elasticsearch.url' => 'http://user:himitsu@127.0.0.1:1']);

        $this->get('/es')->assertOk()->assertSee('Elasticsearch に接続できません（http://127.0.0.1:1）')->assertDontSee('himitsu');
    });

    it('404・500 の文は、それぞれの文のまま', function (): void {
        Http::fakeSequence()->push('{}', 404)->push('だめ', 500);

        $this->get('/es')->assertOk()->assertSee('インデックス rsdt がありません');
        $this->get('/es')->assertOk()->assertSee('Elasticsearch が 500 を返しました: だめ');
    });
});

it('接続先は config の services.elasticsearch.url', function (): void {
    config(['services.elasticsearch.url' => 'http://es.test:9200/']);
    Http::fake(['*' => Http::response('{}')]);

    $this->get('/es')->assertOk();
    Http::assertSent(fn (Request $request) => $request->url() === 'http://es.test:9200/rsdt/_search');
});
