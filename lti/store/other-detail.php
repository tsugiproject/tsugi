<?php

use Tsugi\Core\ContentItem;

require_once __DIR__ . '/other-launches.php';

$deeplink = (isset($LAUNCH->deeplink) && $LAUNCH->deeplink) ? $LAUNCH->deeplink : false;
if ( $deeplink ) {
    $allowLti = $deeplink->allowLtiLinkItem();
} else {
    $allowLti = ContentItem::allowLtiLinkItem();
}

$privacyUrl = (isset($CFG->privacy_url) && is_string($CFG->privacy_url)) ? trim($CFG->privacy_url) : '';
$catalog = array();
if ( $allowLti ) {
    $catalog = storeOtherLaunches($deeplink, storeTenantPlusOn($LAUNCH), $privacyUrl);
}
$item = isset($catalog[$install]) ? $catalog[$install] : null;

if ( ! is_array($item) ) {
    echo '<p>' . __('This launch is not available.') . "</p>\n";
    $OUTPUT->footer();
    return;
}

$title = $item['title'];
$text = $item['text'];
$fa_icon = $item['fa_icon'];
$modal = 'other_' . preg_replace('/[^a-z0-9_]/', '', $item['id']) . '_modal';
?>
<div class="header-back-nav">
    <ol class="breadcrumb">
        <?php // details/launch/{id} is one level deeper than details/{tool}. ?>
        <li><a href="../../index.php"><?= __('Store') ?></a></li>
        <li class="active"><?= htmlent_utf8($title) ?></li>
    </ol>
</div>
<div class="detail-header">
    <div class="title-container">
        <span class="fa <?= htmlspecialchars($fa_icon, ENT_QUOTES, 'UTF-8') ?> detail-header-icon" aria-hidden="true"></span>
        <h1 class="detail-header-text"><?= htmlent_utf8($title) ?></h1>
    </div>
    <div class="install-button-container">
        <button type="button" class="btn btn-success" data-toggle="modal" data-target="#<?= $modal ?>"><span class="fa fa-plus" aria-hidden="true"></span> <?= __('Install') ?></button>
    </div>
</div>
<div class="content-container">
    <div class="summary-column other-detail-copy">
        <?php foreach ( $item['paragraphs'] as $paragraph ) { ?>
            <p><?= htmlent_utf8($paragraph) ?></p>
        <?php } ?>
    </div>
    <div class="details-column">
        <div class="tool-link-container">
            <div class="sidebar-header"><?= __('Target link URI') ?></div>
            <p class="other-detail-url"><?= htmlent_utf8($item['url']) ?></p>
        </div>
        <?php foreach ( $item['facts'] as $label => $value ) { ?>
            <div class="tool-link-container">
                <div class="sidebar-header"><?= htmlent_utf8($label) ?></div>
                <p><?= htmlent_utf8($value) ?></p>
            </div>
        <?php } ?>
    </div>
</div>
<div id="<?= $modal ?>" class="modal fade" role="dialog">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal"><span class="fa fa-times" aria-hidden="true"></span><span class="sr-only"><?= __('Cancel') ?></span></button>
                <h4 class="modal-title"><?= __('Install Learning App') ?></h4>
            </div>
            <div class="modal-body">
                <form method="get" action="../../index.php">
                    <input type="hidden" name="other" value="<?= htmlspecialchars($item['id'], ENT_QUOTES, 'UTF-8') ?>">
                    <div class="form-group">
                        <label for="<?= $modal ?>_title"><?= __('Title') ?></label>
                        <input type="text" class="form-control" id="<?= $modal ?>_title" name="title" value="<?= htmlent_utf8($title) ?>">
                    </div>
                    <div class="form-group">
                        <label for="<?= $modal ?>_description"><?= __('Description') ?></label>
                        <textarea class="form-control" id="<?= $modal ?>_description" rows="5" name="description"><?= htmlent_utf8($text) ?></textarea>
                    </div>
<?php if ( ! $deeplink ) { ?>
                    <div class="form-group">
                        <label for="<?= $modal ?>_target"><?= __('Link Target') ?></label> (<?= __('Not all LMS\'s support all options') ?>)
                        <select id="<?= $modal ?>_target" name="presentationDocumentTarget">
                            <option value="none"><?= __('Any') ?></option>
                            <option value="iframe"><?= __('iFrame') ?></option>
                            <option value="window"><?= __('New Window') ?></option>
                        </select>
                    </div>
<?php } ?>
                    <button type="submit" class="btn btn-primary"><?= __('Submit') ?></button>
                    <button type="button" class="btn btn-link" data-dismiss="modal"><?= __('Cancel') ?></button>
                </form>
            </div>
        </div>
    </div>
</div>
<?php
$OUTPUT->footer();
