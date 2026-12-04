<?php
/**
 * File containing the eZIEEzcImageMagickHandler class.
 *
 * Implements the methods used by the editor (rotate, flip, etc) for image magick.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @copyright Copyright (C) eZ Systems AS.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package ezie
 */
class eZIEEzcImageMagickHandler extends ezcImageImagemagickHandler implements eZIEEzcConversions
{
    /**
    * Sets the filtering region
    *
    * @param array $ (int) $region Array of regions, with 4 keys: h+w & x+y
    * @return void
    */
    private function setRegion( $region )
    {
        if ( $region === null )
            return;

        $this->addFilterOption( $this->getActiveReference(),
            '-region',
            "{$region['w']}x{$region['h']}+{$region['x']}+{$region['y']}"
        );
    }

    /**
     * Adds a rotation filter
     *
     * @param int $angle Rotation angle, 0 <= angle <= 360
     * @param string $color
     * @return void
     */
    public function rotate( $angle, $background = 'FFFFFF' )
    {
        $angle = intval( $angle );
        if ( !is_int( $angle ) || ( $angle < 0 ) || ( $angle > 360 ) )
        {
            throw new ezcBaseValueException( 'angle', $angle, 'int >= 0 && int <= 360' );
        }

        $angle = 360 - $angle;
        $background = "#{$background}";

        $this->addFilterOption(
            $this->getActiveReference(),
            '-background',
            $background
        );

        $this->addFilterOption(
            $this->getActiveReference(),
            '-rotate',
            $angle
        );
    }

    /* (non-PHPdoc)
     * @see extension/ezie/autoloads/eziezc/interfaces/eZIEEzcConversions#horizontalFlip($region)
     */
    public function horizontalFlip( $region = null )
    {
        $this->flipOption( '-flop', $region );
    }

    /* (non-PHPdoc)
     * @see extension/ezie/autoloads/eziezc/interfaces/eZIEEzcConversions#verticalFlip($region)
     */
    public function verticalFlip( $region = null )
    {
        $this->flipOption( '-flip', $region );
    }

    /**
     * Adds a flip (-flip) or flop (-flop) of the image or of a selection
     *
     * -flip and -flop do not honour -region, so a selection (which the GD
     * handler flips on its own) goes through regionOptions().
     *
     * @param string $option -flip or -flop
     * @param array|null $region
     * @return void
     */
    private function flipOption( $option, $region )
    {
        if ( $region === null )
        {
            $this->addFilterOption( $this->getActiveReference(), $option );
            return;
        }
        $this->regionOptions( array( array( $option ) ), $region );
    }

    /**
     * Applies options to a selection only, for the operators that do not honour -region
     *
     * The selection is cut out, the options are applied to it and it is
     * composed back in place. Only integers go into the geometry.
     *
     * @param array $options List of array( option ) or array( option, value )
     * @param array $region
     * @return void
     */
    private function regionOptions( array $options, array $region )
    {
        $reference = $this->getActiveReference();
        $crop = (int)$region['w'] . 'x' . (int)$region['h'] . '+' . (int)$region['x'] . '+' . (int)$region['y'];
        $offset = '+' . (int)$region['x'] . '+' . (int)$region['y'];
        $arguments = array_merge( array( array( '(' ), array( '+clone' ), array( '-crop', $crop ), array( '+repage' ) ),
                                  $options,
                                  array( array( ')' ), array( '-geometry', $offset ), array( '-composite' ) ) );
        if ( $this->passesArgumentList() )
        {
            // the command is an argument list (no shell): one option per argument
            foreach ( $arguments as $argument )
            {
                $this->addFilterOption( $reference, $argument[0], isset( $argument[1] ) ? $argument[1] : null );
            }
            return;
        }

        // the command is a shell string: the parentheses are escaped for the shell
        $words = array();
        foreach ( $arguments as $argument )
        {
            $words[] = $argument[0] === '(' || $argument[0] === ')' ? '\\' . $argument[0] : $argument[0];
            if ( isset( $argument[1] ) )
            {
                $words[] = escapeshellarg( (string)$argument[1] );
            }
        }
        $this->addFilterOption( $reference, implode( ' ', $words ) );
    }

    /**
     * Whether the image conversion component runs ImageMagick with an argument
     * list, as it does since its 1.5 releases of Exponential Components (no
     * shell), or with a command string, as the older releases do
     *
     * @return bool
     */
    private function passesArgumentList()
    {
        static $isList = null;
        if ( $isList === null )
        {
            $isList = true;
            try
            {
                $property = new ReflectionProperty( 'ezcImageImagemagickBaseHandler', 'filterOptions' );
                if ( PHP_VERSION_ID < 80100 )
                {
                    $property->setAccessible( true );
                }
                $saved = $property->getValue( $this );
                $this->addFilterOption( 'ezie-probe', '-probe' );
                $probe = $property->getValue( $this );
                $property->setValue( $this, $saved );
                $isList = isset( $probe['ezie-probe'][0] ) && is_array( $probe['ezie-probe'][0] );
            }
            catch ( ReflectionException $e )
            {
            }
        }
        return $isList;
    }

    /* (non-PHPdoc)
     * @see extension/ezie/autoloads/eziezc/interfaces/eZIEEzcConversions#pixelate($width, $height, $region)
     */
    public function pixelate( $width, $height, $region = null )
    {
        $size = ceil( max( $width, $height ) / 42 );

        if ( $region === null )
        {
            $region = array(
                'x' => 0,
                'y' => 0,
                'w' => $width,
                'h' => $height
            );
        }

        $tmpRegion = array(
            'x' => $region['x'],
            'y' => $region['y'],
            'w' => $size,
            'h' => $size
        );

        $activeReference = $this->getActiveReference();
        $blur = ( $size * 3 ) . 'x' . ( $size * 4 );

        $i = $region['x'];

        $i_max = $region['w'] + $region['x'];
        $j_max = $region['h'] + $region['y'];

        for ( ; $i < $i_max; $i += $size )
        {
            $tmpRegion['x'] = $i;

            $j = $region['y'];
            for ( ; $j < $j_max; $j += $size )
            {
                $tmpRegion['y'] = $j;

                $this->setRegion( $tmpRegion );

                $this->addFilterOption( $activeReference,
                    '-blur',
                    $blur
                );
            }
        }
    }

    /**
     * Places a watermark image at a position and size
     *
     * The parent puts -composite and -geometry in front of the image
     * ("convert -composite -geometry ... image watermark output"), which
     * ImageMagick 7 refuses ("no images found for operation -composite"). The
     * watermark is read after the image and composed onto it instead, which
     * ImageMagick 6 and 7 both take.
     *
     * @param string $image Path to the watermark image
     * @param int $posX
     * @param int $posY
     * @param int|bool $width
     * @param int|bool $height
     * @return void
     */
    public function watermarkAbsolute( $image, $posX, $posY, $width = false, $height = false )
    {
        if ( !is_string( $image ) || !file_exists( $image ) || !is_readable( $image ) )
        {
            throw new ezcBaseValueException( 'image', $image, 'string, path to an image file' );
        }
        foreach ( array( 'posX' => $posX, 'posY' => $posY ) as $name => $value )
        {
            if ( !is_int( $value ) )
            {
                throw new ezcBaseValueException( $name, $value, 'int' );
            }
        }
        foreach ( array( 'width' => $width, 'height' => $height ) as $name => $value )
        {
            if ( !is_int( $value ) && !is_bool( $value ) )
            {
                throw new ezcBaseValueException( $name, $value, 'int/bool' );
            }
        }

        $data = getimagesize( $this->getActiveResource() );
        $posX = ( $posX >= 0 ) ? $posX : $data[0] + $posX;
        $posY = ( $posY >= 0 ) ? $posY : $data[1] + $posY;
        $geometry = ( $width !== false ? (int)$width : '' ) . ( $height !== false ? 'x' . (int)$height : '' ) . "+$posX+$posY";

        $reference = $this->getActiveReference();
        $this->addFilterOption( $reference, $this->passesArgumentList() ? $image : escapeshellarg( $image ) );
        $this->addFilterOption( $reference, '-geometry', $geometry );
        $this->addFilterOption( $reference, '-composite' );
    }

    /*
     * Reimplementation of the very same function of the parent class
     * but without the restriction on the width.
     * See related issue: http://issues.ez.no/IssueView.php?Id=15976&
     *
     * @see lib/ezc/ImageConversion/src/handlers/ezcImageImagemagickHandler#scalePercent($width, $height)
     */
    public function scalePercent( $width, $height )
    {
        if ( !is_int( $height ) || $height < 1 )
        {
            throw new ezcBaseValueException( 'height', $height, 'int > 0' );
        }

        if ( !is_int( $width ) || $width < 1 )
        {
            throw new ezcBaseValueException( 'width', $width, 'int > 0' );
        }
        $this->addFilterOption( $this->getActiveReference(),
            '-resize',
            "{$width}%x{$height}%"
        );
    }

    /* (non-PHPdoc)
     * @see lib/ezc/ImageConversion/src/handlers/ezcImageImagemagickHandler#colorspace($space)
     */
    public function colorspace( $space, $region = null )
    {
        // -colorspace changes the whole image, -region or not
        if ( $region !== null && $space == self::COLORSPACE_GREY )
        {
            $this->regionOptions( array( array( '-colorspace', 'Gray' ) ), $region );
            return;
        }

        $this->setRegion( $region );

        parent::colorspace( $space );
    }

    /* (non-PHPdoc)
     * @see extension/ezie/autoloads/eziezc/interfaces/eZIEEzcConversions#brightness($value)
     */
    public function brightness( $value, $region = null )
    {
        if ( $value < - 255 || $value > 255 )
        {
            throw new ezcBaseValueException( 'value', $value, 'int >= -255 && int <= 255' );
        }
        // 0 = -255
        // 50 = half as bright = -127
        // 100 = regular brightness = 0
        // 150 = 127
        // 200 = twice as bright = 255
        $value = ( 200 * ( $value + 255 ) ) / 512;

        $this->setRegion( $region );
        $this->addFilterOption( $this->getActiveReference(),
            '-modulate',
            $value
        );
    }

    /* (non-PHPdoc)
     * @see extension/ezie/autoloads/eziezc/interfaces/eZIEEzcConversions#contrast($value)
     */
    public function contrast( $value, $region = null )
    {
        if ( $value < - 100 || $value > 100 )
        {
            throw new ezcBaseValueException( 'value', $value, 'int >= -100 && int <= 100' );
        }

        // -contrast is gone from ImageMagick 7 ("option has been replaced"); -brightness-contrast
        // (ImageMagick 6.5.9 and later) takes the editor's -100 to 100 directly
        $this->setRegion( $region );
        $this->addFilterOption(
            $this->getActiveReference(),
            '-brightness-contrast',
            '0x' . (int)round( $value )
        );
    }
}

?>
