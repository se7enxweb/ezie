<?php
/**
 * File containing the eZAutoloadGenerator class.
 *
 * @copyright Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.
 * @copyright Copyright (C) eZ Systems AS.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 * @version //autogentag//
 * @package kernel
 * @author eZIE Team
 */
class eZIEezcImageConverter
{
    /**
     * @var ezcImageConverter
     */
    private $converter;

    /**
    * Instanciantes the image converter with a set of filters
    *
    * @param array(ezcImageFilter) $filter Filters to add to the image converter
    * @return void
    * @throws ezcBaseSettingValueException Error adding the transformation
    */
    public function __construct( $filter )
    {
        $imageINI = eZINI::instance( 'image.ini' );
        $settings = new ezcImageConverterSettings( array( self::handlerSettings( $imageINI ) ) );

        $this->converter = new ezcImageConverter( $settings );

        // The site may allow output formats the editor's handler cannot write
        // (image/webp with the ImageMagick and GD handlers of the image
        // conversion component). A transformation that names one of them
        // cannot be created at all, so only the formats the converter supports
        // are passed on.
        $mimeTypes = array();
        foreach ( (array)$imageINI->variable( 'OutputSettings', 'AllowedOutputFormat' ) as $mimeType )
        {
            if ( $mimeType != '' && $this->converter->allowsOutput( $mimeType ) )
            {
                $mimeTypes[] = $mimeType;
            }
        }
        if ( empty( $mimeTypes ) )
        {
            $mimeTypes = array( 'image/jpeg', 'image/png', 'image/gif' );
        }

        $this->converter->createTransformation( 'transformation', $filter, $mimeTypes );
    }

    /**
     * The handler the editor works with: the first of [ImageConverterSettings]
     * ImageConverters that is enabled and usable here, ImageMagick or GD
     *
     * GD is usable when PHP has it: [GDSettings] HasGD2 only decides how the
     * kernel draws text layers, not whether the GD converter works. ImageMagick
     * is usable when its executable exists. Without either, GD is tried.
     *
     * @param eZINI $imageINI
     * @return ezcImageHandlerSettings
     */
    public static function handlerSettings( eZINI $imageINI )
    {
        foreach ( (array)$imageINI->variable( 'ImageConverterSettings', 'ImageConverters' ) as $imageHandler )
        {
            if ( $imageHandler === 'ImageMagick' && $imageINI->variable( 'ImageMagick', 'IsEnabled' ) == 'true' )
            {
                $executable = self::imageMagickExecutable( $imageINI );
                if ( $executable !== null )
                {
                    return new ezcImageHandlerSettings( 'ImageMagick', 'eZIEEzcImageMagickHandler', array( 'binary' => $executable ) );
                }
                eZDebug::writeWarning( 'The ImageMagick executable of image.ini was not found, the image editor uses GD', __METHOD__ );
            }
            else if ( $imageHandler === 'GD' && $imageINI->variable( 'GD', 'IsEnabled' ) == 'true' && function_exists( 'imagecreatetruecolor' ) )
            {
                return new ezcImageHandlerSettings( 'GD', 'eZIEEzcGDHandler' );
            }
        }
        return new ezcImageHandlerSettings( 'GD', 'eZIEEzcGDHandler' );
    }

    /**
     * The ImageMagick executable configured in image.ini, or null when it does not exist
     *
     * ImageMagick 7 ships "convert" as a link to "magick" that warns on every
     * call ("The convert command is deprecated in IMv7"), and the image
     * conversion component takes any output on stderr as a failure. The
     * executable the link points to is used instead; it takes the same
     * arguments without the warning.
     *
     * @param eZINI $imageINI
     * @return string|null
     */
    public static function imageMagickExecutable( eZINI $imageINI )
    {
        $executable = $imageINI->variable( 'ImageMagick', 'Executable' );
        if ( eZSys::osType() == 'win32' && $imageINI->hasVariable( 'ImageMagick', 'ExecutableWin32' ) )
            $executable = $imageINI->variable( 'ImageMagick', 'ExecutableWin32' );
        else if ( eZSys::osType() == 'mac' && $imageINI->hasVariable( 'ImageMagick', 'ExecutableMac' ) )
            $executable = $imageINI->variable( 'ImageMagick', 'ExecutableMac' );
        else if ( eZSys::osType() == 'unix' && $imageINI->hasVariable( 'ImageMagick', 'ExecutableUnix' ) )
            $executable = $imageINI->variable( 'ImageMagick', 'ExecutableUnix' );

        if ( $imageINI->hasVariable( 'ImageMagick', 'ExecutablePath' ) && $imageINI->variable( 'ImageMagick', 'ExecutablePath' ) )
        {
            $executable = $imageINI->variable( 'ImageMagick', 'ExecutablePath' ) . eZSys::fileSeparator() . $executable;
        }
        else if ( $executable != '' && strpbrk( $executable, '/\\' ) === false )
        {
            $executable = ezcBaseFeatures::findExecutableInPath( $executable );
        }
        if ( !is_string( $executable ) || $executable === '' || !is_file( $executable ) )
        {
            return null;
        }

        $real = realpath( $executable );
        if ( $real !== false && basename( $executable ) !== basename( $real ) &&
             preg_match( '/^magick(\.exe)?$/i', basename( $real ) ) )
        {
            $executable = $real;
        }
        return $executable;
    }

    /**
    * Performs the ezcImageConverter transformation
    *
    * @param  string $src Source image
    * @param  string $dst Destination image
    * @return void
    */
    public function perform( $src, $dst )
    {
        // fetch the input file locally
        $inClusterHandler = eZClusterFileHandler::instance( $src );
        $inClusterHandler->fetch();

        try {
            $this->converter->transform( 'transformation', $src, $dst );
        }
        catch ( Exception $e )
        {
            $inClusterHandler->deleteLocal();
            throw $e;
        }

        // store the output file to the cluster
        $outClusterHandler = eZClusterFileHandler::instance();

        // @todo Check if the local output file can be deleted at that stage. Theorically yes.
        $outClusterHandler->fileStore( $dst, 'image' );
        
        // fixing the file permissions
        eZImageHandler::changeFilePermissions( $dst );
    }

    /**
    * Active ezcImageConverter
    * @return ezcImageConverter
    */
    public function getConverter()
    {
        return $this->converter;
    }
}

?>
