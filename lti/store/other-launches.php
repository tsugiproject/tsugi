<?php

use Tsugi\Core\LTIX;

/**
 * Privacy and Tsugi Plus are store cards without a register.php.
 * The same list feeds the Other launches tab and the details pages.
 *
 * @param mixed $deeplink Deep link object, or false for Content Item
 * @param bool $plusOn
 * @param string $privacyUrl
 * @return array<string, array<string, mixed>>
 */
function storeOtherLaunches($deeplink, $plusOn, $privacyUrl)
{
    global $CFG;
    $items = array();
    if ( is_string($privacyUrl) && trim($privacyUrl) !== '' ) {
        $items['privacy'] = array(
            'id' => 'privacy',
            // Not the tool key. details/privacy belongs to a register.php named privacy.
            'route' => 'launch/privacy',
            'title' => __('Privacy'),
            'text' => __('Place a link that opens the privacy page.'),
            'url' => trim($privacyUrl),
            'fa_icon' => 'fa-user-secret',
            'paragraphs' => array(
                __('This places a resource link that opens the site privacy page. It is not a learning tool, and it does not create a grade column.'),
                __('The card is listed when this site has a privacy page address. You can place the link from a Deep Linking launch or from a Content Item launch.'),
                __('There is no Try It. This is a page address, not a tool in the store test launch.'),
            ),
            'facts' => array(
                __('Launch') => __('Resource link'),
                __('Grade column') => __('None'),
            ),
        );
    }
    if ( $deeplink && $plusOn ) {
        $items['plus'] = array(
            'id' => 'plus',
            // Not the tool key. details/plus belongs to a register.php named plus.
            'route' => 'launch/plus',
            'title' => __('Tsugi Plus'),
            'text' => __('Place a link that opens this LMS course in Tsugi Plus. The first launch creates the course. Another link in the same LMS course opens that same course.'),
            'url' => $CFG->wwwroot . '/plus',
            'fa_icon' => 'fa-graduation-cap',
            'paragraphs' => array(
                __('Tsugi Plus extends an existing LMS course with a fully authorable course environment inside Tsugi. On the first launch, Tsugi automatically creates an empty course, ready for the instructor to author lessons, add learning materials, create graded activities, or import existing course content using an IMS Common Cartridge.'),
                __('The launching LMS remains the system of record for enrollment and grades. Tsugi maintains a synchronized copy of the LMS course roster, and each gradebook column created in Tsugi is replicated in the LMS gradebook. Student grades are automatically communicated back to the LMS.'),
                __('A single LTI 1.3 resource link provides access to the entire Tsugi course. The link itself is not a graded activity. Additional links or course navigation placements within the same LMS course open the same Tsugi course rather than creating duplicate courses.'),
                __('Tsugi Plus runs in its own browser window to support session cookies and provide a full course authoring and learning experience. If launched within an LMS frame, Tsugi prompts the user to open a new window.'),
            ),
            'facts' => array(
                __('Launch') => __('LTI 1.3 resource link'),
                __('Grade column') => __('None'),
                __('Placement') => __('Deep Linking only'),
            ),
        );
    }
    return $items;
}

/**
 * Catalog id for a built-in details path, or null when this is a tool route.
 *
 * Tool keys are a single directory name. These paths have a slash, so they
 * cannot be a register.php key.
 *
 * @param string $route
 * @return string|null
 */
function storeOtherLaunchFromRoute($route)
{
    if ( $route === 'launch/plus' ) {
        return 'plus';
    }
    if ( $route === 'launch/privacy' ) {
        return 'privacy';
    }
    return null;
}

/**
 * True when this launch's tenant has Tsugi Plus turned on.
 *
 * @param object $launch
 */
function storeTenantPlusOn($launch)
{
    global $CFG;
    $keyId = (isset($launch->key) && isset($launch->key->id)) ? (int) $launch->key->id : 0;
    if ( $keyId < 1 ) {
        return false;
    }
    $PDOX = LTIX::getConnection();
    $row = $PDOX->rowDie(
        "SELECT plus FROM {$CFG->dbprefix}lti_key WHERE key_id = :id",
        array(':id' => $keyId)
    );
    return is_array($row) && (int) ($row['plus'] ?? 0) === 1;
}
