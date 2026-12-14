<?php
/**
 * Custom CSS admission policy.
 *
 * Adapted from RAG Sitemap Chatbot Premium’s stylesheet validator.
 */

namespace SideTabCTA;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Validates complete plugin-scoped stylesheets without rewriting accepted CSS.
 */
final class DesignStylesheet
{
    /**
     * Validate a complete stylesheet.
     *
     * @param string $css     Candidate stylesheet.
     * @return string|\WP_Error Original CSS on success.
     */
    public static function validate($css)
    {
        if (!is_string($css)) {
            return self::error('invalid_type');
        }

        // HTML raw-text parsing sees closing tags even inside CSS comments or strings.
        if (stripos($css, '</style') !== false || strpos($css, "\0") !== false) {
            return self::error('forbidden_value');
        }

        if ($css === '') {
            return $css;
        }

        $normalized = self::normalize_for_policy($css);
        if ($normalized === null) {
            return self::error('invalid_structure');
        }

        $compact = preg_replace('/\s+/', '', strtolower($normalized));
        if (!is_string($compact)) {
            return self::error('invalid_structure');
        }

        $forbidden_values = ['<style', '</style', '@import', 'expression(', 'javascript:', 'vbscript:', 'behavior:', '-moz-binding:', 'url(', 'image-set(', 'image(', 'src('];
        foreach ($forbidden_values as $forbidden) {
            if (strpos($compact, $forbidden) !== false) {
                return self::error('forbidden_value');
            }
        }

        $position = 0;
        $error = self::parse_rule_list($css, $position, strlen($css), false);
        if ($error instanceof \WP_Error) {
            return $error;
        }

        self::skip_space_and_comments($css, $position, strlen($css));
        if ($position !== strlen($css)) {
            return self::error('invalid_structure');
        }

        return $css;
    }

    /**
     * Parse a list of qualified rules and approved at-rules.
     *
     * @param string $css        Stylesheet.
     * @param int    $position   Current offset, updated by reference.
     * @param int    $end        Exclusive end offset.
     * @param bool   $stop_brace Stop at a closing brace.
     * @return true|\WP_Error
     */
    private static function parse_rule_list($css, &$position, $end, $stop_brace, &$keyframe_properties = null)
    {
        while ($position < $end) {
            self::skip_space_and_comments($css, $position, $end);
            if ($position >= $end) {
                return $stop_brace ? self::error('invalid_structure') : true;
            }
            if ($css[$position] === '}') {
                if (!$stop_brace) {
                    return self::error('invalid_structure');
                }
                ++$position;
                return true;
            }

            $prelude_start = $position;
            $delimiter = self::find_rule_delimiter($css, $position, $end);
            if ($delimiter === null || $delimiter['char'] !== '{') {
                return self::error('invalid_structure');
            }

            $prelude = trim(substr($css, $prelude_start, $delimiter['position'] - $prelude_start));
            if ($prelude === '') {
                return self::error('invalid_structure');
            }

            $position = $delimiter['position'] + 1;
            if ($prelude[0] === '@') {
                $at_error = self::parse_at_rule($css, $prelude, $position, $end, $keyframe_properties);
                if ($at_error instanceof \WP_Error) {
                    return $at_error;
                }
                continue;
            }

            if (!self::selectors_are_scoped($prelude)) {
                return self::error('invalid_selector', 1 + substr_count($css, "\n", 0, $prelude_start));
            }

            $block = self::consume_declaration_block($css, $position, $end);
            if ($block instanceof \WP_Error) {
                return $block;
            }
        }

        return $stop_brace ? self::error('invalid_structure') : true;
    }

    /**
     * Parse @media or plugin-owned @keyframes.
     *
     * @param string $css      Stylesheet.
     * @param string $prelude  At-rule prelude.
     * @param int    $position Block content offset.
     * @param int    $end      Exclusive end offset.
     * @return true|\WP_Error
     */
    private static function parse_at_rule($css, $prelude, &$position, $end, &$keyframe_properties)
    {
        $normalized = strtolower(trim((string) self::normalize_for_policy($prelude)));
        if (preg_match('/^@media(?:\s|\()/', $normalized)) {
            return self::parse_rule_list($css, $position, $end, true, $keyframe_properties);
        }

        if (!preg_match('/^@(?:-webkit-)?keyframes\s+(stcta-[a-z0-9_-]+)\s*$/i', $normalized)) {
            return self::error('invalid_at_rule');
        }

        while ($position < $end) {
            self::skip_space_and_comments($css, $position, $end);
            if ($position >= $end) {
                return self::error('invalid_structure');
            }
            if ($css[$position] === '}') {
                ++$position;
                return true;
            }

            $selector_start = $position;
            $delimiter = self::find_rule_delimiter($css, $position, $end);
            if ($delimiter === null || $delimiter['char'] !== '{') {
                return self::error('invalid_structure');
            }
            $selector = strtolower(trim((string) self::normalize_for_policy(substr($css, $selector_start, $delimiter['position'] - $selector_start))));
            if (!preg_match('/^(?:(?:from|to|(?:100|[0-9]{1,2})(?:\.[0-9]+)?%)(?:\s*,\s*)?)+$/', $selector)) {
                return self::error('invalid_keyframe', 1 + substr_count($css, "\n", 0, $selector_start));
            }
            $position = $delimiter['position'] + 1;
            $block = self::consume_declaration_block($css, $position, $end, $keyframe_properties);
            if ($block instanceof \WP_Error) {
                return $block;
            }
        }

        return self::error('invalid_structure');
    }

    /** Return properties explicitly animated by the validated design stylesheet. */
    public static function keyframe_properties($css)
    {
        $properties = [];
        if ($css !== '' && strpos($css, '@') !== false) {
            $position = 0;
            self::parse_rule_list($css, $position, strlen($css), false, $properties);
        }
        return $properties;
    }

    /**
     * Consume a declaration block, rejecting nested rules and unbalanced tokens.
     *
     * @param string $css      Stylesheet.
     * @param int    $position Block content offset.
     * @param int    $end      Exclusive end offset.
     * @return true|\WP_Error
     */
    private static function consume_declaration_block($css, &$position, $end, &$properties = null)
    {
        $property_start = $position;
        $quote = '';
        $paren = 0;
        $bracket = 0;
        while ($position < $end) {
            $char = $css[$position];
            if ($quote !== '') {
                if ($char === '\\') {
                    $position += 2;
                    continue;
                }
                if ($char === $quote) {
                    $quote = '';
                }
                ++$position;
                continue;
            }
            if ($char === '/' && $position + 1 < $end && $css[$position + 1] === '*') {
                $close = strpos($css, '*/', $position + 2);
                if ($close === false || $close >= $end) {
                    return self::error('invalid_structure');
                }
                $position = $close + 2;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                ++$paren;
            } elseif ($char === ')') {
                if ($paren === 0) {
                    return self::error('invalid_structure');
                }
                --$paren;
            } elseif ($char === '[') {
                ++$bracket;
            } elseif ($char === ']') {
                if ($bracket === 0) {
                    return self::error('invalid_structure');
                }
                --$bracket;
            } elseif ($char === ':' && $property_start !== null && is_array($properties) && !$paren && !$bracket) {
                $property = self::normalize_for_policy(substr($css, $property_start, $position - $property_start));
                $properties[strtolower(trim($property))] = true;
                $property_start = null;
            } elseif ($char === ';' && !$paren && !$bracket) {
                $property_start = $position + 1;
            } elseif ($char === '{') {
                return self::error('invalid_structure');
            } elseif ($char === '}' && $paren === 0 && $bracket === 0) {
                ++$position;
                return true;
            }
            ++$position;
        }

        return self::error('invalid_structure');
    }

    /**
     * Find the next top-level opening brace or semicolon.
     *
     * @param string $css      Stylesheet.
     * @param int    $position Search offset.
     * @param int    $end      Exclusive end offset.
     * @return array|null
     */
    private static function find_rule_delimiter($css, $position, $end)
    {
        $quote = '';
        $paren = 0;
        $bracket = 0;
        while ($position < $end) {
            $char = $css[$position];
            if ($quote !== '') {
                if ($char === '\\') {
                    $position += 2;
                    continue;
                }
                if ($char === $quote) {
                    $quote = '';
                }
                ++$position;
                continue;
            }
            if ($char === '/' && $position + 1 < $end && $css[$position + 1] === '*') {
                $close = strpos($css, '*/', $position + 2);
                if ($close === false || $close >= $end) {
                    return null;
                }
                $position = $close + 2;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                ++$paren;
            } elseif ($char === ')') {
                if ($paren === 0) {
                    return null;
                }
                --$paren;
            } elseif ($char === '[') {
                ++$bracket;
            } elseif ($char === ']') {
                if ($bracket === 0) {
                    return null;
                }
                --$bracket;
            } elseif (($char === '{' || $char === ';') && $paren === 0 && $bracket === 0) {
                return ['char' => $char, 'position' => $position];
            } elseif ($char === '}') {
                return null;
            }
            ++$position;
        }

        return null;
    }

    /**
     * Confirm that every selector group begins with a plugin-owned selector.
     *
     * @param string $selectors Selector prelude.
     * @return bool
     */
    private static function selectors_are_scoped($selectors)
    {
        $groups = self::split_selector_groups($selectors);
        if ($groups === null || !$groups) {
            return false;
        }
        foreach ($groups as $group) {
            $normalized = trim((string) self::normalize_for_policy($group));
            if (!preg_match('/^(?:nav)?\.stcta(?:--[\w-]+|__[\w-]+)?(?=$|[\s.#:\[>+~])/i', $normalized)) {
                return false;
            }
            if (preg_match('/^(?:nav)?\.stcta(?!__)/i', $normalized) && self::rail_targets_sibling($normalized)) {
                return false;
            }
        }
        return true;
    }

    /** Inspect the first combinator after the rail, ignoring quoted, attribute and function arguments. */
    private static function rail_targets_sibling($selector)
    {
        $depth = 0;
        $quote = '';
        $length = strlen($selector);
        $whitespace = " \t\r\n\f";
        for ($i = 0; $i < $length; ++$i) {
            $char = $selector[$i];
            if ($quote !== '') {
                if ($char === '\\') {
                    ++$i;
                } elseif ($char === $quote) {
                    $quote = '';
                }
            } elseif ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '[' || $char === '(') {
                ++$depth;
            } elseif ($char === ']' || $char === ')') {
                --$depth;
            } elseif ($depth === 0 && strpos($whitespace . '>+~', $char) !== false) {
                $next = $i + strspn($selector, $whitespace, $i);
                return isset($selector[$next]) && ($selector[$next] === '+' || $selector[$next] === '~');
            }
        }
        return false;
    }

    /**
     * Split a selector list at top-level commas.
     *
     * @param string $selectors Selector prelude.
     * @return array|null
     */
    private static function split_selector_groups($selectors)
    {
        $groups = [];
        $start = 0;
        $quote = '';
        $paren = 0;
        $bracket = 0;
        $length = strlen($selectors);
        for ($i = 0; $i < $length; ++$i) {
            $char = $selectors[$i];
            if ($quote !== '') {
                if ($char === '\\') {
                    ++$i;
                } elseif ($char === $quote) {
                    $quote = '';
                }
                continue;
            }
            if ($char === '/' && $i + 1 < $length && $selectors[$i + 1] === '*') {
                $close = strpos($selectors, '*/', $i + 2);
                if ($close === false) {
                    return null;
                }
                $i = $close + 1;
                continue;
            }
            if ($char === '"' || $char === "'") {
                $quote = $char;
            } elseif ($char === '(') {
                ++$paren;
            } elseif ($char === ')') {
                --$paren;
            } elseif ($char === '[') {
                ++$bracket;
            } elseif ($char === ']') {
                --$bracket;
            } elseif ($char === ',' && $paren === 0 && $bracket === 0) {
                $groups[] = substr($selectors, $start, $i - $start);
                $start = $i + 1;
            }
            if ($paren < 0 || $bracket < 0) {
                return null;
            }
        }
        if ($quote !== '' || $paren !== 0 || $bracket !== 0) {
            return null;
        }
        $groups[] = substr($selectors, $start);
        return $groups;
    }

    /**
     * Remove comments and decode CSS escapes for policy comparisons.
     *
     * @param string $value CSS text.
     * @return string|null
     */
    private static function normalize_for_policy($value)
    {
        $result = '';
        $length = strlen($value);
        for ($i = 0; $i < $length; ++$i) {
            if ($value[$i] === '/' && $i + 1 < $length && $value[$i + 1] === '*') {
                $close = strpos($value, '*/', $i + 2);
                if ($close === false) {
                    return null;
                }
                $i = $close + 1;
                continue;
            }
            if ($value[$i] !== '\\') {
                $result .= $value[$i];
                continue;
            }
            if ($i + 1 >= $length || $value[$i + 1] === "\n" || $value[$i + 1] === "\r") {
                return null;
            }
            $hex = '';
            $j = $i + 1;
            while ($j < $length && strlen($hex) < 6 && ctype_xdigit($value[$j])) {
                $hex .= $value[$j];
                ++$j;
            }
            if ($hex !== '') {
                $code = hexdec($hex);
                $result .= $code > 0 && $code < 128 ? chr($code) : '?';
                if ($j < $length && preg_match('/\s/', $value[$j])) {
                    ++$j;
                }
                $i = $j - 1;
            } else {
                $result .= $value[$j];
                $i = $j;
            }
        }
        return $result;
    }

    /**
     * Skip CSS whitespace and comments.
     *
     * @param string $css      Stylesheet.
     * @param int    $position Current offset.
     * @param int    $end      Exclusive end offset.
     * @return void
     */
    private static function skip_space_and_comments($css, &$position, $end)
    {
        while ($position < $end) {
            if (preg_match('/\s/', $css[$position])) {
                ++$position;
                continue;
            }
            if ($css[$position] === '/' && $position + 1 < $end && $css[$position + 1] === '*') {
                $close = strpos($css, '*/', $position + 2);
                if ($close === false || $close >= $end) {
                    $position = $end;
                    return;
                }
                $position = $close + 2;
                continue;
            }
            break;
        }
    }

    /**
     * Build a stable typed error without exposing the rejected CSS.
     *
     * @param string $code Stable error code.
     * @param int|null $line First line of the rule, when its position is known.
     * @return \WP_Error
     */
    private static function error($code, $line = null)
    {
        $messages = [
            'invalid_type' => '自訂 CSS 必須是文字。',
            'invalid_structure' => '請輸入完整 CSS 規則，並檢查大括號、引號及註解。',
            'invalid_selector' => '選擇器須從 .stcta、樣版或元件 class 開始，並將樣式限制在工具列內。',
            'invalid_keyframe' => '動畫影格請使用百分比、from 或 to。',
            'invalid_at_rule' => '可使用 @media 與名稱以 stcta- 開頭的 @keyframes。',
            'forbidden_value' => 'CSS 不能包含 HTML 樣式標籤、外部資源載入或可執行內容。',
        ];
        return new \WP_Error('stcta_css_' . $code, ($line === null ? '' : '自訂 CSS 第 ' . $line . ' 行開始的規則：') . $messages[$code]);
    }
}
