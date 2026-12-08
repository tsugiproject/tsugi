<?php
/**
 * Public course catalog listing. Tabs only when both enrolled and other rows exist.
 *
 * Expected: $rows, optional $enrolled_rows / $other_rows
 */
if ( ! isset($rows) || ! is_array($rows) ) {
    $rows = array();
}
if ( ! isset($enrolled_rows) || ! is_array($enrolled_rows) || ! isset($other_rows) || ! is_array($other_rows) ) {
    list($enrolled_rows, $other_rows) = \Tsugi\Controllers\Catalog::partitionRows($rows);
}
$show_tabs = count($enrolled_rows) > 0 && count($other_rows) > 0;
?>
<main class="container" id="main-content">
    <div class="tsugi-catalog-page-head">
        <h1><?= __('Course catalog') ?></h1>
    </div>
    <?php if ( count($rows) < 1 ) { ?>
        <p><?= __('No courses are listed yet.') ?></p>
    <?php } elseif ( $show_tabs ) { ?>
        <ul class="nav nav-tabs tsugi-catalog-tabs" role="tablist">
            <li class="active" role="presentation">
                <a href="#catalog-enrolled" id="catalog-enrolled-tab" data-toggle="tab" role="tab" aria-controls="catalog-enrolled" aria-selected="true"><?= htmlspecialchars(__('Courses you are enrolled in')) ?></a>
            </li>
            <li role="presentation">
                <a href="#catalog-other" id="catalog-other-tab" data-toggle="tab" role="tab" aria-controls="catalog-other" aria-selected="false"><?= htmlspecialchars(__('Other courses')) ?></a>
            </li>
        </ul>
        <div class="tab-content tsugi-catalog-tab-content">
            <div class="tab-pane fade active in" id="catalog-enrolled" role="tabpanel" aria-labelledby="catalog-enrolled-tab">
                <?php $rows = $enrolled_rows; include __DIR__ . '/cards.inc.php'; ?>
            </div>
            <div class="tab-pane fade" id="catalog-other" role="tabpanel" aria-labelledby="catalog-other-tab">
                <?php $rows = $other_rows; include __DIR__ . '/cards.inc.php'; ?>
            </div>
        </div>
    <?php } elseif ( count($enrolled_rows) > 0 ) { ?>
        <h2 class="tsugi-catalog-section-head"><?= htmlspecialchars(__('Courses you are enrolled in')) ?></h2>
        <?php $rows = $enrolled_rows; include __DIR__ . '/cards.inc.php'; ?>
    <?php } else { ?>
        <?php $rows = $other_rows; include __DIR__ . '/cards.inc.php'; ?>
    <?php } ?>
</main>
