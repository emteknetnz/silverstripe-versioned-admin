<?php

namespace SilverStripe\VersionedAdmin\Interfaces;

/**
 * A provider of a view for the archive admin
 */
interface ArchiveViewProvider
{
    /**
     * Returns whether the archive panel should be shown
     *
     * @return boolean
     */
    public function isArchiveFieldEnabled();
}
