<?php

namespace App\Support;

/**
 * X の投稿文の文字数（重み付き）計算と URL 判定
 *
 * X の仕様（twitter-text v3）に合わせた簡易実装：
 * - 上限は 280（重み付き）
 * - ラテン文字など一部の範囲は 1、日本語などそれ以外は 2
 * - URL は長さに関係なく 23
 */
class XText
{
    public const MAX_WEIGHTED_LENGTH = 280;
    public const URL_WEIGHT = 23;

    /** 投稿の推定料金（USD）：X API 従量課金 2026年時点 */
    public const COST_WITHOUT_URL = 0.015;
    public const COST_WITH_URL = 0.200;

    private const URL_PATTERN = '~https?://[^\s<>"\x{3000}]+|(?<![\w@.])(?:[a-z0-9-]+\.)+(?:com|net|org|jp|io|co|me|info|dev|app)(?:/[^\s<>"\x{3000}]*)?~iu';

    /** 重みが 1 になる Unicode 範囲 */
    private const LIGHT_RANGES = [
        [0x0000, 0x10FF],
        [0x2000, 0x200D],
        [0x2010, 0x201F],
        [0x2032, 0x2037],
    ];

    public static function containsUrl(string $text): bool
    {
        return (bool) preg_match(self::URL_PATTERN, $text);
    }

    public static function weightedLength(string $text): int
    {
        $text = \Normalizer::isNormalized($text) ? $text : (\Normalizer::normalize($text) ?: $text);

        $length = 0;
        $rest = preg_replace_callback(self::URL_PATTERN, function () use (&$length) {
            $length += self::URL_WEIGHT;

            return '';
        }, $text);

        foreach (preg_split('//u', (string) $rest, -1, PREG_SPLIT_NO_EMPTY) as $char) {
            $code = mb_ord($char, 'UTF-8');
            $light = false;
            foreach (self::LIGHT_RANGES as [$from, $to]) {
                if ($code >= $from && $code <= $to) {
                    $light = true;
                    break;
                }
            }
            $length += $light ? 1 : 2;
        }

        return $length;
    }

    public static function estimatedCost(string $text): float
    {
        return self::containsUrl($text) ? self::COST_WITH_URL : self::COST_WITHOUT_URL;
    }

    /** 無料で投稿画面を開くための X の Web Intent URL */
    public static function intentUrl(string $text): string
    {
        return 'https://x.com/intent/post?text='.rawurlencode($text);
    }
}
