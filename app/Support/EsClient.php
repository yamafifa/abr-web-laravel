<?php

namespace App\Support;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

/**
 * Elasticsearch の REST API を呼ぶ（専用のパッケージは入れず、Laravel の HTTP クライアントを使う）
 * 接続先は config の services.elasticsearch.url（.env の ES_URL）
 * 接続できない・エラーが返った・応答が JSON でないときは EsException（404 のときは $notFound が true）
 */
class EsClient
{
    private readonly string $url;

    public function __construct(?string $url = null)
    {
        $this->url = rtrim($url ?? (string) config('services.elasticsearch.url'), '/');
    }

    public function post(string $path, array $body): array
    {
        return $this->send('post', $path, $body);
    }

    public function get(string $path): array
    {
        return $this->send('get', $path);
    }

    private function send(string $method, string $path, ?array $body = null): array
    {
        try {
            $req = Http::connectTimeout(2)->timeout(10)->acceptJson();
            $res = $method === 'post' ? $req->post($this->url.$path, $body) : $req->get($this->url.$path);
        } catch (ConnectionException $e) {
            $url = preg_replace('#//.*@#', '//', $this->url); // ユーザー名・パスワードは画面に出さない
            throw new EsException("Elasticsearch に接続できません（{$url}）: {$e->getMessage()}");
        } catch (RequestException $e) {
            // エラーの応答（502 など）の本文が途中で切れたとき
            throw EsException::unreadable("{$e->response->status()} の応答が途中で切れました");
        }
        if ($res->status() === 404) {
            throw new EsException("Elasticsearch が 404 を返しました（{$path}）", notFound: true);
        }
        if (! $res->successful()) {
            throw new EsException("Elasticsearch が {$res->status()} を返しました: ".mb_substr($res->body(), 0, 300));
        }

        $json = $res->json();

        return is_array($json) ? $json : throw EsException::unreadable(mb_substr($res->body(), 0, 300));
    }
}
