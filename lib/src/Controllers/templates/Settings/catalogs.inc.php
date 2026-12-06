<?php
/**
 * Named catalogs for this course.
 *
 * Expected: $catalogs (list of name/url arrays), $edit (array|null),
 * $edit_index (int|null), $save_url, $catalogs_url, $catalog_doc_url
 */
if ( ! isset($catalogs) || ! is_array($catalogs) ) {
    $catalogs = array();
}
if ( ! isset($edit) || ! is_array($edit) ) {
    $edit = null;
}
if ( ! isset($edit_index) ) {
    $edit_index = null;
}
$editing = is_array($edit);
$edit_name = $editing && isset($edit['name']) ? (string) $edit['name'] : '';
$edit_url = $editing && isset($edit['url']) ? (string) $edit['url'] : '';
if ( ! isset($catalogs_url) || ! is_string($catalogs_url) ) {
    $catalogs_url = isset($save_url) && is_string($save_url) ? $save_url : '';
}
if ( ! isset($catalog_doc_url) || ! is_string($catalog_doc_url) || $catalog_doc_url === '' ) {
    global $CFG;
    $root = (isset($CFG->wwwroot) && is_string($CFG->wwwroot)) ? rtrim($CFG->wwwroot, '/') : '';
    $catalog_doc_url = $root . '/docs/json-catalog.html';
}
?>
<p><?= __('Catalogs this course can search from a lesson when placing a Web Link.  ') ?>
<?= __('A catalog is a source of URLs, published as JSON in a form based on JSON Feed 1.1.') ?>
<a href="<?= htmlspecialchars($catalog_doc_url, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener noreferrer"><?= __('Read the JSON Catalog documentation') ?></a>.</p>

<?php if ( count($catalogs) < 1 ) { ?>
<p><?= __('No catalogs yet.') ?></p>
<?php } else { ?>
<table class="table table-striped">
    <thead>
        <tr>
            <th><?= __('Name') ?></th>
            <th><?= __('URL') ?></th>
            <th></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ( $catalogs as $i => $catalog ) {
        $name = isset($catalog['name']) ? (string) $catalog['name'] : '';
        $url = isset($catalog['url']) ? (string) $catalog['url'] : '';
        $edit_link = $catalogs_url . (strpos($catalogs_url, '?') === false ? '?' : '&') . 'catalog=' . (int) $i;
        ?>
        <tr>
            <td><?= htmlspecialchars($name) ?></td>
            <td style="word-break: break-all;"><?= htmlspecialchars($url) ?></td>
            <td>
                <a class="btn btn-default btn-sm" href="<?= htmlspecialchars($edit_link) ?>"><?= __('Edit') ?></a>
                <?php if ( $i > 0 ) { ?>
                <form method="post" action="<?= htmlspecialchars($save_url) ?>" style="display:inline;">
                    <?= \Tsugi\Controllers\Settings::csrfField() ?>
                    <input type="hidden" name="catalog_action" value="move">
                    <input type="hidden" name="move_dir" value="up">
                    <input type="hidden" name="catalog_index" value="<?= (int) $i ?>">
                    <button type="submit" class="btn btn-default btn-sm"><?= __('Up') ?></button>
                </form>
                <?php } ?>
                <?php if ( $i < count($catalogs) - 1 ) { ?>
                <form method="post" action="<?= htmlspecialchars($save_url) ?>" style="display:inline;">
                    <?= \Tsugi\Controllers\Settings::csrfField() ?>
                    <input type="hidden" name="catalog_action" value="move">
                    <input type="hidden" name="move_dir" value="down">
                    <input type="hidden" name="catalog_index" value="<?= (int) $i ?>">
                    <button type="submit" class="btn btn-default btn-sm"><?= __('Down') ?></button>
                </form>
                <?php } ?>
                <form method="post" action="<?= htmlspecialchars($save_url) ?>" style="display:inline;" onsubmit="return confirm(<?= htmlspecialchars(json_encode(__('Delete this catalog?')), ENT_QUOTES, 'UTF-8') ?>);">
                    <?= \Tsugi\Controllers\Settings::csrfField() ?>
                    <input type="hidden" name="catalog_action" value="delete">
                    <input type="hidden" name="catalog_index" value="<?= (int) $i ?>">
                    <button type="submit" class="btn btn-default btn-sm"><?= __('Delete') ?></button>
                </form>
            </td>
        </tr>
    <?php } ?>
    </tbody>
</table>
<?php } ?>

<h2><?= $editing ? __('Edit catalog') : __('Add catalog') ?></h2>
<form method="post" action="<?= htmlspecialchars($save_url) ?>">
    <?= \Tsugi\Controllers\Settings::csrfField() ?>
    <input type="hidden" name="catalog_action" value="save">
    <input type="hidden" name="catalog_index" value="<?= $editing ? (int) $edit_index : '' ?>">
    <div class="form-group" style="max-width:48em;">
        <label for="catalog-name"><?= __('Name') ?></label>
        <input type="text" class="form-control" id="catalog-name" name="name" required maxlength="200" value="<?= htmlspecialchars($edit_name, ENT_QUOTES, 'UTF-8') ?>">
    </div>
    <div class="form-group" style="max-width:48em;">
        <label for="catalog-url"><?= __('URL') ?></label>
        <input type="url" class="form-control" id="catalog-url" name="url" required value="<?= htmlspecialchars($edit_url, ENT_QUOTES, 'UTF-8') ?>" placeholder="https://">
    </div>
    <p>
        <button type="submit" class="btn btn-primary"><?= $editing ? __('Save catalog') : __('Add catalog') ?></button>
        <?php if ( $editing ) { ?>
        <a href="<?= htmlspecialchars($catalogs_url) ?>" class="btn btn-default"><?= __('Cancel') ?></a>
        <?php } ?>
    </p>
</form>
