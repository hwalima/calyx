<?php

if (!function_exists('__')) {
    function __($key = null, $replace = [], $locale = null)
    {
        if (session()->get('local') != null) {
            $path = resource_path() . "/lang/" . session()->get('local') . ".json";
            if (!file_exists($path)) {
                // fopen(resource_path() . "/lang/" . session()->get('local') . ".json", "w");
                file_put_contents(resource_path() . "/lang/" . session()->get('local') . ".json", '{}');
            }
            $website = json_decode(file_get_contents(resource_path("/lang/" . session()->get('local') . ".json")), true);

            $key = preg_replace('/\s+/S', " ", $key);

            if (array_key_exists($key, $website)) {
                if (session()->get('local') == null) {
                    return $key;
                }
                return calyxReplacePlaceholders($website[$key], $replace);
            }

            $website[$key] = $key;
            file_put_contents(resource_path("/lang/" . session()->get('local') . ".json"), json_encode($website));
            if (session()->get('local') == null) {
                return $key;
            }
            return calyxReplacePlaceholders($key, $replace);
        }
        if (is_null($key)) {
            return $key;
        }
        return trans($key, $replace, $locale);
    }
}

if (!function_exists('calyxReplacePlaceholders')) {
    /** Fill :name, :Name and :NAME placeholders, the way Laravel's translator does. */
    function calyxReplacePlaceholders($line, $replace = [])
    {
        if (!is_string($line) || empty($replace) || !is_array($replace)) {
            return $line;
        }
        $pairs = [];
        foreach ($replace as $k => $v) {
            $v = (string) $v;
            $pairs[':' . ucfirst($k)] = ucfirst($v);
            $pairs[':' . strtoupper($k)] = strtoupper($v);
            $pairs[':' . $k] = $v;
        }
        uksort($pairs, fn ($a, $b) => strlen($b) <=> strlen($a));
        return strtr($line, $pairs);
    }
}
