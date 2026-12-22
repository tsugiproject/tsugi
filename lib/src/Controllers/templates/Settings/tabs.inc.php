<?php
/**
 * Course Settings tabs: Theme, Navigation, Images, Badges, Catalogs, Joiners,
 * External Tools, External Links, Import, Export, Course Copy, Delete, Configuration.
 *
 * Expected: $setup_url, $navigation_url, $images_url, $badges_url, $tools_url,
 * $lesson_links_url, $import_url, $export_url, $copy_url, $delete_url,
 * $catalogs_url, $joiners_url, $configuration_url,
 * $setup_tab ('theme'|'navigation'|'images'|'badges'|'tools'|'links'|'import'|'export'|'copy'|'delete'|'catalogs'|'joiners'|'configuration')
 */
if ( ! isset($setup_tab) ) {
    $setup_tab = 'theme';
}
if ( ! isset($navigation_url) ) {
    $navigation_url = $setup_url;
}
if ( ! isset($images_url) ) {
    $images_url = $setup_url;
}
if ( ! isset($badges_url) || ! is_string($badges_url) || $badges_url === '' ) {
    $query = strpos($setup_url, '?');
    $path = $query === false ? $setup_url : substr($setup_url, 0, $query);
    $tail = $query === false ? '' : substr($setup_url, $query);
    $badges_url = rtrim($path, '/') . '/badges' . $tail;
}
if ( ! isset($tools_url) ) {
    $tools_url = $setup_url;
}
if ( ! isset($lesson_links_url) || ! is_string($lesson_links_url) || $lesson_links_url === '' ) {
    $lesson_links_url = $tools_url;
    $query = strpos($tools_url, '?');
    $path = $query === false ? $tools_url : substr($tools_url, 0, $query);
    $tail = $query === false ? '' : substr($tools_url, $query);
    if ( substr($path, -6) === '/tools' ) {
        $lesson_links_url = $path.'/links'.$tail;
    }
}
if ( ! isset($import_url) ) {
    $import_url = $setup_url;
}
if ( ! isset($export_url) ) {
    $export_url = $setup_url;
}
if ( ! isset($copy_url) || ! is_string($copy_url) || $copy_url === '' ) {
    $copy_url = \Tsugi\Controllers\Settings::copyTabUrl($export_url);
}
if ( ! isset($delete_url) ) {
    $delete_url = $setup_url;
}
if ( ! isset($configuration_url) || ! is_string($configuration_url) || $configuration_url === '' ) {
    $query = strpos($setup_url, '?');
    $path = $query === false ? $setup_url : substr($setup_url, 0, $query);
    $tail = $query === false ? '' : substr($setup_url, $query);
    $configuration_url = rtrim($path, '/') . '/configuration' . $tail;
}
if ( ! isset($catalogs_url) || ! is_string($catalogs_url) || $catalogs_url === '' ) {
    $query = strpos($setup_url, '?');
    $path = $query === false ? $setup_url : substr($setup_url, 0, $query);
    $tail = $query === false ? '' : substr($setup_url, $query);
    $catalogs_url = rtrim($path, '/') . '/catalogs' . $tail;
}
if ( ! isset($joiners_url) || ! is_string($joiners_url) || $joiners_url === '' ) {
    $query = strpos($setup_url, '?');
    $path = $query === false ? $setup_url : substr($setup_url, 0, $query);
    $tail = $query === false ? '' : substr($setup_url, $query);
    $joiners_url = rtrim($path, '/') . '/joiners' . $tail;
}
?>
<h1><?= htmlspecialchars(\Tsugi\Controllers\Settings::courseHeadingTitle()) ?></h1>
<ul class="nav nav-tabs">
  <li class="<?= $setup_tab === 'theme' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($setup_url) ?>"><?= __('Theme') ?></a>
  </li>
  <li class="<?= $setup_tab === 'navigation' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($navigation_url) ?>"><?= __('Navigation') ?></a>
  </li>
  <li class="<?= $setup_tab === 'images' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($images_url) ?>"><?= __('Images') ?></a>
  </li>
  <li class="<?= $setup_tab === 'badges' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($badges_url) ?>"><?= __('Badges') ?></a>
  </li>
  <li class="<?= $setup_tab === 'catalogs' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($catalogs_url) ?>"><?= __('Catalogs') ?></a>
  </li>
  <li class="<?= $setup_tab === 'joiners' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($joiners_url) ?>"><?= __('Joiners') ?></a>
  </li>
  <li class="<?= $setup_tab === 'tools' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($tools_url) ?>"><?= __('External Tools') ?></a>
  </li>
  <li class="<?= $setup_tab === 'links' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($lesson_links_url) ?>"><?= __('External Links') ?></a>
  </li>
  <li class="<?= $setup_tab === 'import' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($import_url) ?>"><?= __('Import') ?></a>
  </li>
  <li class="<?= $setup_tab === 'export' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($export_url) ?>"><?= __('Export') ?></a>
  </li>
  <li class="<?= $setup_tab === 'copy' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($copy_url) ?>"><?= __('Course Copy') ?></a>
  </li>
  <li class="<?= $setup_tab === 'delete' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($delete_url) ?>"><?= __('Delete') ?></a>
  </li>
  <li class="<?= $setup_tab === 'configuration' ? 'active' : '' ?>">
    <a href="<?= htmlspecialchars($configuration_url) ?>"><?= __('Configuration') ?></a>
  </li>
</ul>
