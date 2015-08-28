<?php

namespace ContentEgg\application\helpers;

/**
 * ArrayHelper class file
 * 
 * @author keywordrush.com <support@keywordrush.com>
 * @link http://www.keywordrush.com/
 * @copyright Copyright &copy; 2015 keywordrush.com
 * 
 */
class ArrayHelper {

    /**
     * @link: http://php.net/manual/ru/function.array-diff-assoc.php#111675
     */
    public static function array_diff_assoc_recursive($array1, $array2)
    {
        $difference = array();
        foreach ($array1 as $key => $value)
        {
            if (is_array($value))
            {
                if (!isset($array2[$key]) || !is_array($array2[$key]))
                {
                    $difference[$key] = $value;
                } else
                {
                    $new_diff = array_diff_assoc_recursive($value, $array2[$key]);
                    if (!empty($new_diff))
                        $difference[$key] = $new_diff;
                }
            } else if (!array_key_exists($key, $array2) || $array2[$key] !== $value)
            {
                $difference[$key] = $value;
            }
        }
        return $difference;
    }

}
