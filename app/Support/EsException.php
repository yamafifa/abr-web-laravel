<?php

namespace App\Support;

use RuntimeException;

/** Elasticsearch に接続できない・エラーが返った・応答を読めないとき。notFound は 404（インデックスが無いなど） */
class EsException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $notFound = false)
    {
        parent::__construct($message);
    }

    /** 応答が JSON でない・思った形でないとき */
    public static function unreadable(string $reason): self
    {
        return new self('Elasticsearch の応答を読めませんでした: '.$reason);
    }
}
