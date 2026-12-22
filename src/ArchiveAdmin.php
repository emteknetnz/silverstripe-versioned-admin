<?php

namespace SilverStripe\VersionedAdmin;

use SilverStripe\Admin\ModelAdmin;

/**
 * Archive admin is the CMS section that lists archived records from versioned objects.
 * It carries the section's menu and permission statics. The archive is served by the API.
 */
class ArchiveAdmin extends ModelAdmin
{
    private static $url_segment = 'archive';

    private static $menu_title = 'Archive';

    private static $menu_icon_class = 'font-icon-box';
}
