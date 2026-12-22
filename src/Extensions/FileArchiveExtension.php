<?php

namespace SilverStripe\VersionedAdmin\Extensions;

use SilverStripe\Assets\AssetControlExtension;
use SilverStripe\Assets\File;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Extension;
use SilverStripe\VersionedAdmin\Interfaces\ArchiveViewProvider;

/**
 * Adds a archive view for Files
 *
 * @extends Extension<File>
 */
class FileArchiveExtension extends Extension implements ArchiveViewProvider
{
    /**
     * The files archive is only useful if archived assets are stored
     * so this checks if this option is enabled
     *
     * @return boolean
    */
    public function isArchiveFieldEnabled()
    {
        // This should really only check File.keep_archived_assets, though it was originally
        // only checking AssetControlExtension.keep_archived_assets, so keeping that for BC
        return Config::inst()->get(AssetControlExtension::class, 'keep_archived_assets')
          || Config::inst()->get(File::class, 'keep_archived_assets');
    }
}
