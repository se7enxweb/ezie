<?php
/**
* File containing the eZIEImageToolFlipVer class.
* 
* @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
* @copyright Copyright (C) 1999-2014 eZ Systems AS. All rights reserved.
* @license http://ez.no/licenses/gnu_gpl GNU GPL v2
* @version //autogentag//
* @package ezie
*/
class eZIEImageToolFlipVertically extends eZIEImageAction
{
    /**
     * Creates a vertical flip filter
     * @param  array(int) $region Affected region, as an array of 4 keys: w, h, x, y
     * @return array( ezcImageFilter )
     */
    static function filter( $region = null )
    {
        return array(
            new ezcImageFilter(
                'verticalFlip',
                array(
                    'region' => $region
                )
            )
        );
    }
}

?>