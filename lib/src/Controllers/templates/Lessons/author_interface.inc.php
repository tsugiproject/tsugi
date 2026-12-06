<?php
/**
 * Author Interface Template
 * 
 * This file contains the HTML/CSS/JavaScript for the lesson authoring interface.
 * It's included by Lessons.php controller - no references to /lms directory.
 * 
 * Variables expected:
 * - $lessons_title: HTML-escaped lessons title
 * - $lessons_file_escaped: HTML-escaped lessons file path
 * - $lessons_json: JSON-encoded lessons data for JavaScript
 * - $export_url: session-bearing URL to download the saved document
 * - $export_v2_url: session-bearing URL to download Lessons JSON v2
 * - $import_url: session-bearing URL to POST an uploaded lessons.json
 * - $files_json_url: session-bearing URL for course Files JSON (picker)
 * - $files_home_url: session-bearing URL for the Files tool
 * - $quiz1_home_url, $quiz1_list: Quiz1 picker for native quiz items
 * - $course_resource_link_ids: link keys already used in this course
 * - $pages_json_url, $pages_home_url, $pages_add_url: Pages picker
 * - $lessons_json_url, $pages_base, $app_home: link picker
 */
?>
<style>
.lesson-author {
    max-width: 1400px;
    margin: 0 auto;
    padding: 20px;
}

.lesson-author-header {
    background: #f5f5f5;
    padding: 20px;
    border-radius: 4px;
    margin-bottom: 20px;
}

.lesson-author-header h1 {
    margin: 0 0 10px 0;
    color: #333;
}

.lesson-author-header .info {
    color: #666;
    font-size: 14px;
}

.author-io {
    margin-top: 12px;
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
}

.author-io form {
    display: inline;
    margin: 0;
}

.author-io input[type="file"] {
    display: none;
}

.author-fold-toolbar {
    display: flex;
    gap: 0.5rem;
    margin: 0 0 14px;
}

.author-fold-toolbar button {
    font: inherit;
    font-size: 0.85rem;
    line-height: 1.4;
    background: #fff;
    border: 1px solid #ccc;
    border-radius: 4px;
    padding: 0.12rem 0.55rem;
    cursor: pointer;
}

.author-fold-toolbar button:hover {
    background: #f0f0f0;
}

.module-container {
    background: white;
    border: 1px solid #ddd;
    border-radius: 4px;
    margin-bottom: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.1);
}

.module-header {
    background: #f8f9fa;
    padding: 15px 20px;
    border-bottom: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.module-header:hover {
    background: #e9ecef;
}

.drag-handle {
    cursor: grab;
    color: #999;
    padding: 8px 6px;
    margin-right: 8px;
    user-select: none;
    display: inline-flex;
    flex-direction: column;
    justify-content: center;
    align-items: center;
    opacity: 0.6;
    transition: opacity 0.2s;
    position: relative;
    width: 12px;
    pointer-events: auto;
    z-index: 10;
}

.drag-handle:hover {
    opacity: 1;
    color: #666;
}

.drag-handle:active {
    cursor: grabbing;
}

.drag-handle::before {
    content: "";
    position: absolute;
    left: 2px;
    top: 50%;
    transform: translateY(-50%);
    width: 3px;
    height: 14px;
    background: currentColor;
    border-radius: 2px;
    box-shadow: 5px 0 0 currentColor;
}

.module-title {
    font-size: 18px;
    font-weight: 600;
    color: #333;
    margin: 0;
    display: flex;
    align-items: center;
    gap: 10px;
}

.module-icon {
    font-size: 18px;
    color: #666;
}

.module-actions {
    display: flex;
    gap: 10px;
}

.btn {
    padding: 6px 12px;
    border: 1px solid #ccc;
    background: white;
    border-radius: 3px;
    cursor: pointer;
    font-size: 14px;
    text-decoration: none;
    color: #333;
    display: inline-block;
}

.btn:hover {
    background: #f0f0f0;
}

.btn-primary {
    background: #007bff;
    color: white;
    border-color: #007bff;
}

.btn-primary:hover {
    background: #0056b3;
    border-color: #0056b3;
}

.btn-danger {
    background: #dc3545;
    color: white;
    border-color: #dc3545;
}

.btn-danger:hover {
    background: #c82333;
    border-color: #bd2130;
}

.btn-success {
    background: #28a745;
    color: white;
    border-color: #28a745;
}

.btn-success:hover {
    background: #218838;
    border-color: #1e7e34;
}

.btn-icon {
    padding: 6px 10px;
    min-width: 32px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 16px;
    background: white;
    color: #333;
    border-color: #ccc;
}

.btn-icon:hover {
    background: #f0f0f0;
}

.module-body {
    padding: 20px;
    display: block;
    transition: max-height 0.3s ease-out, padding 0.3s ease-out, opacity 0.2s ease-out;
    overflow: hidden;
    max-height: 10000px;
    opacity: 1;
}

.module-body.collapsed {
    max-height: 0;
    padding: 0 20px;
    opacity: 0;
    overflow: hidden;
}

.expand-toggle {
    cursor: pointer;
    color: #666;
    font-size: 14px;
    padding: 4px 8px;
    border: none;
    background: transparent;
    user-select: none;
    display: inline-flex;
    align-items: center;
    transition: transform 0.2s ease;
}

.expand-toggle:hover {
    color: #333;
}

.expand-toggle.collapsed {
    transform: rotate(-90deg);
}

.expand-toggle::before {
    content: "▼";
    font-size: 12px;
    margin-right: 4px;
}

.module-description {
    margin-bottom: 15px;
    padding: 10px 12px;
    color: #666;
    font-size: 14px;
    line-height: 1.5;
    border-radius: 3px;
}

.module-description-edit {
    display: block;
    width: 100%;
    text-align: left;
    background: #fafafa;
    border: 1px dashed #ccc;
    cursor: pointer;
}

.module-description-edit:hover {
    border-color: #007bff;
    background: #f0f7ff;
}

.module-description-edit.module-description-empty {
    color: #999;
    font-style: italic;
}

.items-list {
    margin-top: 20px;
}

.item {
    background: white;
    border: 1px solid #ddd;
    border-radius: 3px;
    margin-bottom: 10px;
    padding: 15px;
    position: relative;
    display: flex;
    align-items: center;
    gap: 10px;
    cursor: default;
}

.item:hover {
    border-color: #007bff;
    box-shadow: 0 2px 4px rgba(0,0,0,0.1);
}

.item-content {
    flex: 1;
}

.item-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
    width: 100%;
}

.item-type {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 24px;
    height: 24px;
    border-radius: 3px;
    font-size: 14px;
    color: white;
    margin-right: 8px;
}

.item-type.header { display: none; }
.item-type.video { background: #dc3545; }
.item-type.reference { background: #17a2b8; }
.item-type.discussion { background: #ffc107; color: #333; }
.item-type.lti { background: #28a745; }
.item-type.quiz { background: #20c997; }
.item-type.assignment { background: #fd7e14; }
.item-type.slide { background: #6f42c1; }
.item-type.file { background: #6c757d; }
.item-type.page { background: #0d6efd; }

.file-picker-summary {
    margin-top: 8px;
    padding: 8px 10px;
    background: #f8f9fa;
    border: 1px solid #ddd;
    border-radius: 3px;
    font-size: 13px;
    color: #555;
}

.file-picker-empty {
    margin: 0 0 8px;
    color: #666;
    font-size: 14px;
}

.item-title {
    font-weight: 600;
    color: #333;
    margin: 0;
    flex: 1;
    margin-left: 10px;
}

.item.header-item {
    background: #f8f9fa;
    border-left: 3px solid #007bff;
}

.header-toggle {
    cursor: pointer;
    color: #666;
    font-size: 14px;
    padding: 4px 8px;
    border: none;
    background: transparent;
    user-select: none;
    display: inline-flex;
    align-items: center;
    transition: transform 0.2s ease;
    margin-right: 8px;
}

.header-toggle:hover {
    color: #333;
}

.header-toggle.collapsed {
    transform: rotate(-90deg);
}

.header-toggle::before {
    content: "▼";
    font-size: 12px;
}

.item.collapsed-section {
    display: none !important;
    /* Hide from sortable as well - these items won't be draggable when collapsed */
}

.item-actions {
    display: flex;
    gap: 5px;
}

.btn-icon .publish-on {
    color: #0b874b;
}

.btn-icon .publish-off {
    color: #8d959f;
}

.item-details {
    margin-top: 10px;
    padding-top: 10px;
    border-top: 1px solid #eee;
}

.item-details label {
    display: block;
    font-weight: 600;
    margin-bottom: 5px;
    color: #555;
    font-size: 13px;
}

.item-details input,
.item-details textarea,
.item-details select {
    width: 100%;
    padding: 6px;
    border: 1px solid #ccc;
    border-radius: 3px;
    font-size: 13px;
    box-sizing: border-box;
    margin-bottom: 10px;
}

.custom-fields {
    margin-top: 10px;
}

.custom-field {
    display: flex;
    gap: 10px;
    margin-bottom: 10px;
    align-items: center;
}

.custom-field input {
    flex: 1;
    margin-bottom: 0;
}

.add-item-btn,
.add-module-btn {
    margin-top: 15px;
}

.save-bar {
    position: fixed;
    bottom: 0;
    left: 0;
    right: 0;
    background: #333;
    color: white;
    padding: 15px 20px;
    box-shadow: 0 -2px 10px rgba(0,0,0,0.2);
    display: flex;
    justify-content: space-between;
    align-items: center;
    z-index: 1000;
}

.save-bar.hidden {
    display: none;
}

.save-bar .message {
    flex: 1;
}

.save-bar .actions {
    display: flex;
    gap: 10px;
}

.ui-sortable-placeholder {
    height: 50px;
    background: #f0f0f0;
    border: 2px dashed #007bff;
    border-radius: 3px;
    margin-bottom: 10px;
    visibility: visible !important;
}

.ui-sortable-helper {
    opacity: 0.8;
    box-shadow: 0 4px 8px rgba(0,0,0,0.2);
}

.modal {
    display: none;
    position: fixed;
    z-index: 2000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    background-color: rgba(0,0,0,0.5);
}

.modal-content {
    background-color: white;
    margin: 5% auto;
    padding: 20px;
    border-radius: 4px;
    width: 90%;
    max-width: 680px;
    max-height: 80vh;
    overflow-y: auto;
}

.modal-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding-bottom: 10px;
    border-bottom: 1px solid #ddd;
}

.modal-header h2 {
    margin: 0;
}

#lti-place-modal {
    z-index: 2100;
}

#lti-place-modal .modal-content.lti-place-wide {
    max-width: 960px;
    height: 88vh;
    overflow: hidden;
    display: flex;
    flex-direction: column;
}

#lti-place-modal .modal-content.lti-place-wide #lti-place-body {
    flex: 1;
    min-height: 0;
    display: flex;
    flex-direction: column;
}

#lti-place-frame {
    flex: 1;
    width: 100%;
    min-height: 0;
    border: 1px solid #ccc;
}

.lti-place-choice {
    display: block;
    width: 100%;
    text-align: left;
    margin-bottom: 8px;
}

.lti-place-search {
    color: #0b70c4;
    margin-left: 0.4em;
}

.close {
    font-size: 28px;
    font-weight: bold;
    cursor: pointer;
    color: #aaa;
}

.close:hover {
    color: #000;
}

.form-group {
    margin-bottom: 15px;
}

.form-group label {
    display: block;
    font-weight: 600;
    margin-bottom: 5px;
    color: #555;
}

.form-group input,
.form-group textarea,
.form-group select {
    width: 100%;
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 3px;
    font-size: 14px;
    box-sizing: border-box;
}

.form-group textarea {
    min-height: 80px;
    resize: vertical;
}

.form-group-radios {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
}

.form-group-radios label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-weight: 400;
    margin: 0;
}

.form-group-radios input[type="radio"] {
    width: auto;
    margin: 0;
}

.catalog-picker-load {
    display: flex;
    gap: 8px;
    align-items: center;
}

.catalog-picker-load input {
    flex: 1 1 auto;
    width: auto;
    min-width: 0;
}

.catalog-picker-load .btn {
    flex: 0 0 auto;
}

.catalog-picker-items {
    margin-top: 8px;
    max-height: 240px;
    overflow: auto;
    border: 1px solid #ddd;
    border-radius: 3px;
    background: #fff;
}

.catalog-picker-item {
    display: block;
    width: 100%;
    text-align: left;
    background: #fff;
    border: 0;
    border-bottom: 1px solid #eee;
    padding: 8px 10px;
    cursor: pointer;
    font: inherit;
    color: inherit;
}

.catalog-picker-item:last-child {
    border-bottom: 0;
}

.catalog-picker-item:hover,
.catalog-picker-item.is-selected {
    background: #f0f7ff;
}

.catalog-picker-item strong {
    display: block;
    font-weight: 600;
}

.catalog-picker-item span {
    display: block;
    margin-top: 2px;
    color: #555;
    font-size: 13px;
    white-space: pre-wrap;
}

#catalog-modal {
    z-index: 2200;
}

#catalog-modal .catalog-picker-items {
    max-height: 50vh;
}

.catalog-choice {
    display: block;
    width: 100%;
    margin: 0 0 8px;
    text-align: left;
    word-break: break-all;
}

#catalog-search {
    width: 100%;
    box-sizing: border-box;
    margin: 8px 0;
    padding: 8px;
    border: 1px solid #ccc;
    border-radius: 3px;
    font-size: 14px;
}

.icon-picker-toolbar {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
}

.icon-picker-preview {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    min-height: 24px;
    color: #333;
    font-size: 14px;
}

.icon-picker-preview .fa {
    width: 1.4em;
    text-align: center;
    font-size: 20px;
    color: #555;
}

.icon-picker-none,
.icon-picker-name {
    color: #666;
}

.icon-picker-search {
    margin-bottom: 8px;
}

.icon-picker-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(36px, 1fr));
    gap: 4px;
    max-height: 196px;
    overflow-y: auto;
    padding: 6px;
    border: 1px solid #ddd;
    border-radius: 3px;
    background: #fafafa;
}

.icon-picker-choice {
    width: 36px;
    height: 36px;
    padding: 0;
    border: 1px solid transparent;
    background: white;
    border-radius: 3px;
    cursor: pointer;
    color: #444;
    font-size: 16px;
}

.icon-picker-choice:hover {
    background: #e8f1ff;
    border-color: #b6d4fe;
}

.icon-picker-choice.selected {
    background: #007bff;
    color: white;
    border-color: #007bff;
}

.form-actions {
    margin-top: 20px;
    display: flex;
    justify-content: flex-end;
    gap: 10px;
}

.loading-overlay {
    display: none;
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    z-index: 3000;
    justify-content: center;
    align-items: center;
    flex-direction: column;
    color: white;
    font-size: 16px;
}

.loading-overlay.active {
    display: flex;
}

.loading-spinner {
    border: 4px solid rgba(255, 255, 255, 0.3);
    border-top: 4px solid white;
    border-radius: 50%;
    width: 40px;
    height: 40px;
    animation: spin 1s linear infinite;
    margin-bottom: 10px;
}

@keyframes spin {
    0% { transform: rotate(0deg); }
    100% { transform: rotate(360deg); }
}

@media (prefers-reduced-motion: reduce) {
    .loading-spinner {
        animation: none;
        border-top-color: rgba(255, 255, 255, 0.6);
    }
}
<?php \Tsugi\UI\CKEditor::renderStyles(['includeLinkPicker' => true, 'includeLinkUnderline' => false]); ?>
</style>

<div class="lesson-author">
    <div class="lesson-author-header">
        <h1><?= $lessons_title ?></h1>
        <div class="info">
            <?= $lessons_file_escaped ?>
        </div>
        <div class="author-io">
            <a class="btn" href="<?= htmlspecialchars($export_url) ?>"><?= __('Export lessons.json') ?></a>
            <a class="btn" href="<?= htmlspecialchars($export_v2_url) ?>"><?= __('Export lessons.json v2') ?></a>
            <form id="lessons-import-form" onsubmit="return false;">
                <input type="file" id="lessons-import-file" name="file" accept=".json,application/json" />
                <button type="button" class="btn" onclick="document.getElementById('lessons-import-file').click()"><?= __('Import lessons.json') ?></button>
            </form>
        </div>
    </div>

    <div class="author-fold-toolbar">
        <button type="button" onclick="setAuthorFolds(true)"><?= __('Expand all') ?></button>
        <button type="button" onclick="setAuthorFolds(false)"><?= __('Collapse all') ?></button>
    </div>

    <div id="modules-container">
        <!-- Modules will be rendered here -->
    </div>

    <div class="add-module-btn">
        <button type="button" class="btn btn-icon" onclick="addModule()" title="Add Module" aria-label="Add module">
            <i class="fa fa-plus" aria-hidden="true"></i>
        </button>
    </div>
</div>

<div id="save-bar" class="save-bar hidden">
    <div class="message">You have unsaved changes</div>
    <div class="actions">
        <button type="button" class="btn btn-success" onclick="saveChanges()">Save Changes</button>
        <button type="button" class="btn" onclick="discardChanges()">Discard</button>
    </div>
</div>

<!-- Modal for editing items -->
<div id="catalog-modal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="catalog-modal-title">Catalogs</h2>
            <button type="button" class="close" onclick="closeCatalogModal()" aria-label="Close">&times;</button>
        </div>
        <div id="catalog-modal-body"></div>
    </div>
</div>

<div id="item-modal" class="modal">
    <div class="modal-content">
        <div class="modal-header">
            <h2 id="modal-title">Edit Item</h2>
            <button type="button" class="close" onclick="closeModal()" aria-label="Close">&times;</button>
        </div>
        <div id="modal-body">
            <!-- Form will be inserted here -->
        </div>
    </div>
</div>

<div id="lti-place-modal" class="modal">
    <div class="modal-content" id="lti-place-panel">
        <div class="modal-header">
            <h2 id="lti-place-title">Place tool</h2>
            <button type="button" class="close" onclick="closeLtiPlacementModal()" aria-label="Close">&times;</button>
        </div>
        <div id="lti-place-body"></div>
    </div>
</div>

<?php \Tsugi\UI\CKEditor::renderLinkPickerModal('Choose a link'); ?>

<!-- Loading overlay for drag-and-drop updates -->
<div id="loading-overlay" class="loading-overlay" role="status" aria-live="polite" aria-busy="false">
    <div class="loading-spinner" aria-hidden="true"></div>
    <div id="loading-overlay-text">Updating structure...</div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script src="https://code.jquery.com/ui/1.13.2/jquery-ui.min.js"></script>
<script>
var lessonsData = <?= $lessons_json ?>;
if (!lessonsData.lessons_json_version) {
    lessonsData.lessons_json_version = 2;
}
var filesJsonUrl = <?= json_encode($files_json_url ?? '') ?>;
var filesHomeUrl = <?= json_encode($files_home_url ?? '') ?>;
var pagesJsonUrl = <?= json_encode($pages_json_url ?? '') ?>;
var pagesHomeUrl = <?= json_encode($pages_home_url ?? '') ?>;
var pagesAddUrl = <?= json_encode($pages_add_url ?? '') ?>;
var lessonsJsonUrl = <?= json_encode($lessons_json_url ?? '') ?>;
var pagesBase = <?= json_encode($pages_base ?? '') ?>;
var filesBase = filesHomeUrl;
var appHome = <?= json_encode($app_home ?? '') ?>;
var quiz1HomeUrl = <?= json_encode($quiz1_home_url ?? '') ?>;
var quiz1Quizzes = <?= json_encode($quiz1_list ?? array()) ?>;
var ltiToolsUrl = <?= json_encode($lti_tools_url ?? '') ?>;
var ltiTools = <?= json_encode($lti_tools ?? array()) ?>;
var courseResourceLinkIds = <?= json_encode($course_resource_link_ids ?? array()) ?>;
var courseLinkPublished = <?= json_encode($course_link_published ?? array(), JSON_FORCE_OBJECT) ?>;
var courseLinkDue = <?= json_encode($course_link_due ?? array(), JSON_FORCE_OBJECT) ?>;
var courseCanPublish = <?= ! empty($course_can_publish) ? 'true' : 'false' ?>;
var ltiContentById = <?= json_encode($lti_content_rows ?? array(), JSON_FORCE_OBJECT) ?>;
var courseCatalogs = <?= json_encode(array_values($course_catalogs ?? array())) ?>;
var currentPageId = null;
<?php \Tsugi\UI\CKEditor::renderLinkPickerScript(); ?>
let courseFilesCache = null;
let coursePagesCache = null;
let catalogItems = [];
let catalogRequest = 0;
let filePickerState = emptyFilePickerState();
let hasChanges = false;
let savedLtiResourceLinkIds = {};
let savedLtiContentIds = {};
let savedQuizIds = {};
let editingOpenedItem = null;
let editingItemIndex = null;
let editingModuleIndex = null;
let editingAfterItemIndex = null;
let draftItem = null;

function emptyFilePickerState() {
    return { sha256: '', filename: '', href: '', content_type: '', path: '' };
}

const FA_ICON_SAFE = /^fa-[a-z0-9-]+$/;
const LESSON_FA_ICONS = [
    'fa-archive', 'fa-area-chart', 'fa-balance-scale', 'fa-bar-chart-o', 'fa-bell',
    'fa-bicycle', 'fa-bolt', 'fa-book', 'fa-bookmark', 'fa-briefcase', 'fa-bug',
    'fa-building', 'fa-calculator', 'fa-calendar', 'fa-camera', 'fa-check',
    'fa-check-circle', 'fa-check-square-o', 'fa-child', 'fa-circle', 'fa-circle-o',
    'fa-clock-o', 'fa-cloud', 'fa-code', 'fa-code-fork', 'fa-cog', 'fa-cogs',
    'fa-comment', 'fa-comments', 'fa-compass', 'fa-credit-card', 'fa-css3',
    'fa-cubes', 'fa-database', 'fa-desktop', 'fa-diamond', 'fa-dot-circle-o',
    'fa-download', 'fa-envelope', 'fa-exclamation-triangle', 'fa-external-link',
    'fa-female', 'fa-file-audio-o', 'fa-file-code-o', 'fa-file-excel-o',
    'fa-file-image-o', 'fa-file-o', 'fa-file-pdf-o', 'fa-file-powerpoint-o',
    'fa-file-text-o', 'fa-file-video-o', 'fa-file-word-o', 'fa-files-o', 'fa-film',
    'fa-filter', 'fa-fire', 'fa-flag', 'fa-flask', 'fa-folder', 'fa-folder-open',
    'fa-font', 'fa-gamepad', 'fa-gavel', 'fa-gears', 'fa-github', 'fa-globe',
    'fa-graduation-cap', 'fa-hand-o-right', 'fa-handshake-o', 'fa-hdd-o',
    'fa-header', 'fa-headphones', 'fa-heartbeat', 'fa-heart', 'fa-home',
    'fa-html5', 'fa-inbox', 'fa-info-circle', 'fa-key', 'fa-keyboard-o',
    'fa-language', 'fa-laptop', 'fa-leaf', 'fa-lightbulb-o', 'fa-line-chart',
    'fa-link', 'fa-list', 'fa-list-ol', 'fa-list-ul', 'fa-lock', 'fa-magic',
    'fa-male', 'fa-map', 'fa-map-marker', 'fa-medkit', 'fa-microphone',
    'fa-mobile', 'fa-money', 'fa-moon-o', 'fa-music', 'fa-newspaper-o',
    'fa-paint-brush', 'fa-paper-plane', 'fa-paperclip', 'fa-paw', 'fa-pencil',
    'fa-pencil-square-o', 'fa-percent', 'fa-picture-o', 'fa-pie-chart',
    'fa-play', 'fa-play-circle', 'fa-plug', 'fa-plus-circle', 'fa-puzzle-piece',
    'fa-question-circle', 'fa-quote-left', 'fa-rocket', 'fa-rss', 'fa-search',
    'fa-server', 'fa-share-alt', 'fa-shield', 'fa-signal', 'fa-sitemap',
    'fa-smile-o', 'fa-square-o', 'fa-star', 'fa-sun-o', 'fa-table', 'fa-tablet',
    'fa-tag', 'fa-tags', 'fa-terminal', 'fa-th', 'fa-th-list', 'fa-thumb-tack',
    'fa-ticket', 'fa-times-circle', 'fa-tree', 'fa-trophy', 'fa-university',
    'fa-unlock', 'fa-upload', 'fa-user', 'fa-user-circle', 'fa-users',
    'fa-video-camera', 'fa-volume-up', 'fa-wifi', 'fa-wrench', 'fa-youtube-play'
];

function sanitizeFaIcon(value) {
    const v = String(value || '').trim();
    return FA_ICON_SAFE.test(v) ? v : '';
}

function applyPickedIcon(obj, inputSelector) {
    const iconVal = sanitizeFaIcon($(inputSelector).val());
    if (iconVal) {
        obj.icon = iconVal;
    } else {
        delete obj.icon;
    }
}

function iconPickerHtml(inputId, currentValue, noneLabel) {
    const current = sanitizeFaIcon(currentValue);
    const emptyLabel = noneLabel || 'None';
    const icons = LESSON_FA_ICONS.slice();
    if (current && icons.indexOf(current) === -1) {
        icons.unshift(current);
    }
    const buttons = icons.map(function(name) {
        const sel = name === current ? ' selected' : '';
        return '<button type="button" class="icon-picker-choice' + sel + '" data-icon="' + name +
            '" title="' + name + '" aria-label="' + name + '"><i class="fa ' + name +
            '" aria-hidden="true"></i></button>';
    }).join('');
    const preview = current
        ? '<i class="fa ' + escapeHtml(current) + '" aria-hidden="true"></i>'
        : '<span class="icon-picker-none">—</span>';
    return `
        <div class="icon-picker" data-input="${inputId}" data-empty-label="${escapeHtml(emptyLabel)}">
            <input type="hidden" id="${inputId}" value="${escapeHtml(current)}">
            <div class="icon-picker-toolbar">
                <span class="icon-picker-preview">
                    ${preview}
                    <span class="icon-picker-name">${current ? escapeHtml(current) : escapeHtml(emptyLabel)}</span>
                </span>
                <button type="button" class="btn icon-picker-clear">Clear</button>
            </div>
            <input type="search" class="icon-picker-search" placeholder="Search icons…" autocomplete="off">
            <div class="icon-picker-grid" role="listbox">${buttons}</div>
        </div>
    `;
}

function bindIconPickers($scope) {
    $scope.find('.icon-picker').each(function() {
        bindIconPicker(this);
    });
}

function bindIconPicker(root) {
    const $root = $(root);
    if ($root.data('icon-picker-bound')) {
        return;
    }
    $root.data('icon-picker-bound', true);
    const $input = $root.find('input[type="hidden"]');
    const $preview = $root.find('.icon-picker-preview');
    const emptyLabel = $root.attr('data-empty-label') || 'None';

    function setIcon(name) {
        const value = sanitizeFaIcon(name);
        $input.val(value);
        $root.find('.icon-picker-choice').removeClass('selected');
        if (value) {
            $root.find('.icon-picker-choice[data-icon="' + value + '"]').addClass('selected');
            $preview.html('<i class="fa ' + escapeHtml(value) + '" aria-hidden="true"></i>' +
                '<span class="icon-picker-name">' + escapeHtml(value) + '</span>');
        } else {
            $preview.html('<span class="icon-picker-none">—</span>' +
                '<span class="icon-picker-name">' + escapeHtml(emptyLabel) + '</span>');
        }
    }

    $root.on('click', '.icon-picker-choice', function() {
        setIcon($(this).attr('data-icon'));
    });
    $root.on('click', '.icon-picker-clear', function() {
        setIcon('');
    });
    $root.on('input', '.icon-picker-search', function() {
        const q = String($(this).val() || '').toLowerCase().replace(/^fa-/, '');
        $root.find('.icon-picker-choice').each(function() {
            const name = ($(this).attr('data-icon') || '').toLowerCase();
            $(this).toggle(name.indexOf(q) !== -1);
        });
    });
}

function isHeadingItem(item) {
    return !!(item && (item.type === 'heading' || item.type === 'header'));
}

function discussionRlidBase(title) {
    let slug = String(title || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    if (!slug) {
        slug = 'topic';
    }
    if (slug.length > 40) {
        slug = slug.substring(0, 40).replace(/_+$/g, '');
    }
    return 'discussion_' + slug;
}

function collectUsedResourceLinkIds(skipModuleIndex, skipItemIndex) {
    const used = {};
    function add(id) {
        if (typeof id === 'string') {
            id = id.trim();
            if (id) {
                used[id] = true;
            }
        }
    }
    (lessonsData.discussions || []).forEach(function(d) { add(d && d.resource_link_id); });
    (lessonsData.launches || []).forEach(function(d) { add(d && d.resource_link_id); });
    (lessonsData.modules || []).forEach(function(mod, mi) {
        (mod.items || []).forEach(function(item, ii) {
            if (mi === skipModuleIndex && ii === skipItemIndex) {
                return;
            }
            add(item && item.resource_link_id);
        });
        (mod.discussions || []).forEach(function(d) { add(d && d.resource_link_id); });
        (mod.lti || []).forEach(function(d) { add(d && d.resource_link_id); });
    });
    return used;
}

function claimResourceLinkId(requested, used) {
    let rlid = String(requested || '').trim();
    if (!rlid) {
        return '';
    }
    if (!used[rlid]) {
        used[rlid] = true;
        return rlid;
    }
    const base = rlid;
    let n = 2;
    while (used[base + '_' + n]) {
        n++;
        if (n > 50) {
            rlid = base + '_' + Math.random().toString(16).slice(2, 8);
            used[rlid] = true;
            return rlid;
        }
    }
    rlid = base + '_' + n;
    used[rlid] = true;
    return rlid;
}

function usedResourceLinkIdsForItem(ownId) {
    const used = collectUsedResourceLinkIds(editingModuleIndex, editingItemIndex);
    const keep = String(ownId || '').trim();
    (courseResourceLinkIds || []).forEach(function(id) {
        if (typeof id !== 'string') {
            return;
        }
        id = id.trim();
        if (id && id !== keep) {
            used[id] = true;
        }
    });
    return used;
}

function ltiResourceLinkId(title, ownId) {
    const field = document.getElementById('edit-resource-link-id');
    const requested = field ? field.value.trim() : '';
    const used = usedResourceLinkIdsForItem(ownId);
    if (!requested) {
        return allocateLtiRlid(title, used);
    }
    return claimResourceLinkId(requested, used);
}

function allocateLtiRlid(title, used) {
    let slug = String(title || '').toLowerCase().replace(/[^a-z0-9]+/g, '_').replace(/^_+|_+$/g, '');
    if (!slug) {
        slug = 'link';
    }
    if (slug.length > 40) {
        slug = slug.substring(0, 40).replace(/_+$/g, '');
    }
    const base = 'lti_' + slug;
    let rlid = base;
    let n = 2;
    while (used[rlid]) {
        rlid = base + '_' + n;
        n++;
        if (n > 50) {
            rlid = base + '_' + Math.random().toString(16).slice(2, 8);
            break;
        }
    }
    used[rlid] = true;
    return rlid;
}

function allocateDiscussionRlid(title, used) {
    const base = discussionRlidBase(title);
    let rlid = base;
    let n = 2;
    while (used[rlid]) {
        rlid = base + '_' + n;
        n++;
        if (n > 50) {
            rlid = base + '_' + Math.random().toString(16).slice(2, 8);
            break;
        }
    }
    used[rlid] = true;
    return rlid;
}

function itemEditorKind(item) {
    if (!item || !item.type) return 'heading';
    if (isHeadingItem(item)) return 'heading';
    const type = item.type;
    // Dropdown / legacy types win so a leftover subtype cannot keep the old form.
    if (type === 'video') return 'video';
    if (type === 'discussion') return 'discussion';
    if (type === 'assignment') return 'assignment';
    if (type === 'file') return 'file';
    if (type === 'html_page') return 'page';
    if (type === 'slide' || type === 'slides') return 'slide';
    if (type === 'reference') return 'reference';
    if (type === 'lti') return 'lti';
    if (type === 'quiz') return 'quiz';
    const sub = item.subtype || '';
    if (sub === 'video') return 'video';
    if (sub === 'discussion') return 'discussion';
    if (sub === 'assignment') return 'assignment';
    if (sub === 'slides') return 'slide';
    if (sub === 'reference') return 'reference';
    if (type === 'web_link') return 'reference';
    return 'reference';
}

function itemFoundationalType(item) {
    const kind = itemEditorKind(item);
    if (kind === 'heading' || kind === 'header') {
        return 'heading';
    }
    if (kind === 'discussion' || kind === 'lti' || kind === 'file' || kind === 'quiz' || kind === 'page') {
        return kind === 'page' ? 'html_page' : kind;
    }
    return 'web_link';
}

function itemLinkSubtype(item) {
    const kind = itemEditorKind(item);
    if (kind === 'video') {
        return 'video';
    }
    if (kind === 'assignment') {
        return 'assignment';
    }
    if (kind === 'slide') {
        return 'slides';
    }
    if (item && item.subtype === 'solution') {
        return 'solution';
    }
    return 'reference';
}

function quiz1ById(id) {
    const qid = parseInt(id, 10) || 0;
    if (!qid) {
        return null;
    }
    return (quiz1Quizzes || []).find(function(q) { return q.id === qid; }) || null;
}

function pageById(id) {
    const pid = parseInt(id, 10) || 0;
    if (!pid) {
        return null;
    }
    return (coursePagesCache || []).find(function(p) { return parseInt(p.id, 10) === pid; }) || null;
}

function pageItemHref(logicalKey) {
    if (!logicalKey) {
        return '';
    }
    return <?= json_encode(\Tsugi\Controllers\Pages::ROUTE) ?> + '/' + encodeURIComponent(logicalKey);
}

function dueValueForEditor(item, linkDue, published) {
    const itemDue = item && typeof item.due === 'string' ? item.due : '';
    const link = typeof linkDue === 'string' ? linkDue : '';
    if (published && link) {
        return link;
    }
    if (itemDue) {
        return itemDue;
    }
    return link;
}

function dueDateFieldHtml(due, payload) {
    const encoded = escapeHtml(JSON.stringify(payload || {}));
    return `
            <div class="form-group">
                <label>Due date:</label>
                <input type="date" class="form-control" id="edit-due-date" value="${escapeHtml(due || '')}" data-due="${encoded}" onchange="saveDueDate()">
                <p class="help-block">11:59 PM on that day. Until this is published, the date is stored on the lesson. After it is published, changing it here also updates the link.</p>
            </div>
    `;
}

function applyDueValue(target, due) {
    if (!target || typeof target !== 'object') {
        return;
    }
    const value = /^\d{4}-\d{2}-\d{2}$/.test(due || '') ? due : '';
    if (value) {
        target.due = value;
    } else {
        delete target.due;
    }
}

function rememberItemDue(due) {
    applyDueValue(draftItem, due);
}

function storeOpenedItemDue(due) {
    if (editingItemIndex === null || !lessonsData.modules || !lessonsData.modules[editingModuleIndex]) {
        return;
    }
    const stored = lessonsData.modules[editingModuleIndex].items[editingItemIndex];
    applyDueValue(stored, due);
}

function applyDueFromForm(item) {
    const el = document.getElementById('edit-due-date');
    if (!el || !item) {
        return;
    }
    if (item.type !== 'lti' && item.type !== 'quiz') {
        delete item.due;
        return;
    }
    const due = (el.value || '').trim();
    if (/^\d{4}-\d{2}-\d{2}$/.test(due)) {
        item.due = due;
    } else {
        delete item.due;
    }
}

function saveDueDate() {
    const el = document.getElementById('edit-due-date');
    if (!el) {
        return;
    }
    let payload = {};
    try {
        payload = JSON.parse(el.getAttribute('data-due') || '{}');
    } catch (e) {
        return;
    }
    const due = (el.value || '').trim();
    if (due && !/^\d{4}-\d{2}-\d{2}$/.test(due)) {
        alert('Enter a due date as YYYY-MM-DD.');
        return;
    }
    rememberItemDue(due);
    if (!payload.published) {
        return;
    }
    payload.action = 'set-due';
    payload.due = due;
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: payload,
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success) {
                alert(result.error || 'Could not save that due date.');
                return;
            }
            const due = result.due || '';
            rememberItemDue(due);
            storeOpenedItemDue(due);
            if (payload.content_id && ltiContentById[String(payload.content_id)]) {
                ltiContentById[String(payload.content_id)].due = due;
            }
            if (payload.quiz_id) {
                const quiz = quiz1ById(payload.quiz_id);
                if (quiz) {
                    quiz.due = due;
                }
            }
            if (payload.resource_link_id) {
                courseLinkDue[String(payload.resource_link_id)] = due;
            }
        },
        error: function() {
            alert('Could not save that due date.');
        }
    });
}

function quizPickerFieldsHtml(item) {
    const selected = parseInt(item.quiz_id, 10) || 0;
    const found = quiz1ById(selected);
    const manage = quiz1HomeUrl
        ? `<div class="file-picker-summary"><a href="${escapeHtml(quiz1HomeUrl)}" target="_blank" rel="noopener noreferrer">Manage quizzes</a></div>`
        : '';
    let missingNote = '';
    let missingOption = '';
    if (selected && !found) {
        const missingLabel = escapeHtml((item.title || ('Quiz ' + selected))) + ' — missing from this course';
        missingOption = `<option value="${selected}" selected>${missingLabel}</option>`;
        missingNote = `<p class="help-block">This lesson still points at quiz ${selected}, which is not in this course. Students do not see it. Keep it, pick another quiz, or delete the item.</p>`;
    }
    let picker;
    if ((!quiz1Quizzes || !quiz1Quizzes.length) && !selected) {
        picker = `<p>No quizzes in this course yet. <a href="${escapeHtml(quiz1HomeUrl)}" target="_blank" rel="noopener noreferrer">Create a quiz</a>, then come back and add it here.</p>
            <input type="hidden" id="edit-quiz-id" value="">`;
    } else {
        const options = (quiz1Quizzes || []).map(function(q) {
            const label = escapeHtml(q.title || ('Quiz ' + q.id)) + ' (' + (q.question_count || 0) + ' questions)';
            return `<option value="${q.id}" ${q.id === selected && found ? 'selected' : ''}>${label}</option>`;
        }).join('');
        picker = `
            <div class="form-group">
                <label>Quiz:</label>
                <select id="edit-quiz-id" onchange="onQuizPicked()">
                    <option value="">Choose a quiz…</option>
                    ${missingOption}
                    ${options}
                </select>
                ${missingNote}
                ${manage}
            </div>
        `;
    }
    return `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}" placeholder="Defaults to the quiz title">
            </div>
            ${picker}
            ${dueDateFieldHtml(
                dueValueForEditor(item, found && found.link_id ? (found.due || '') : '', !!(found && found.published)),
                {quiz_id: found && found.link_id ? selected : 0, published: (found && found.published) ? 1 : 0}
            )}
    `;
}

function quizItemIsPublished(item) {
    const quiz = quiz1ById(item && item.quiz_id);
    return !!(quiz && quiz.published);
}

function ltiItemIsPublished(item) {
    if (item && typeof item.published === 'boolean') {
        return item.published;
    }
    const id = item && item.resource_link_id ? String(item.resource_link_id) : '';
    if (id && courseLinkPublished && Object.prototype.hasOwnProperty.call(courseLinkPublished, id)) {
        return !!courseLinkPublished[id];
    }
    return false;
}

function rememberSavedLtiLinks() {
    savedLtiResourceLinkIds = {};
    savedLtiContentIds = {};
    (lessonsData.modules || []).forEach(function(mod) {
        (mod.items || []).forEach(function(item) {
            if (!item || item.type !== 'lti') {
                return;
            }
            const id = String(item.resource_link_id || '').trim();
            if (id) {
                savedLtiResourceLinkIds[id] = true;
            }
            const contentId = parseInt(item.content_id, 10) || 0;
            if (contentId > 0) {
                savedLtiContentIds[contentId] = true;
            }
        });
    });
}

function rememberSavedQuizIds() {
    savedQuizIds = {};
    (lessonsData.modules || []).forEach(function(mod) {
        (mod.items || []).forEach(function(item) {
            if (!item || item.type !== 'quiz') {
                return;
            }
            const id = parseInt(item.quiz_id, 10) || 0;
            if (id > 0) {
                savedQuizIds[id] = true;
            }
        });
    });
}

function noteLtiLinksAfterSave() {
    (lessonsData.modules || []).forEach(function(mod) {
        (mod.items || []).forEach(function(item) {
            if (!item || item.type !== 'lti') {
                return;
            }
            const id = String(item.resource_link_id || '').trim();
            if (!id || Object.prototype.hasOwnProperty.call(courseLinkPublished, id)) {
                return;
            }
            courseLinkPublished[id] = false;
        });
    });
    rememberSavedLtiLinks();
    rememberSavedQuizIds();
}

function publishBlockedReason(kind, id) {
    if (hasChanges) {
        return 'Save the lesson before changing publish.';
    }
    if (kind === 'quiz') {
        const quizId = parseInt(id, 10) || 0;
        if (quizId < 1 || !savedQuizIds[quizId]) {
            return 'Save the lesson before changing publish.';
        }
        return '';
    }
    if (kind === 'lti-content') {
        const contentId = parseInt(id, 10) || 0;
        if (contentId < 1 || !savedLtiContentIds[contentId]) {
            return 'Save the lesson before changing publish.';
        }
        return '';
    }
    const linkId = String(id || '').trim();
    if (!linkId || !savedLtiResourceLinkIds[linkId]) {
        return 'Save the lesson before changing publish.';
    }
    const legacy = lessonLtiItemByResourceLinkId(linkId);
    if (legacy && !ltiItemIsProvisioned(legacy)) {
        return 'Provision this tool before changing publish.';
    }
    return '';
}

function ltiContentIsPublished(contentId) {
    const row = ltiContentById[String(contentId)];
    return !!(row && row.published);
}

function publishButtonHtml(item) {
    let kind = itemEditorKind(item);
    if (kind !== 'lti' && kind !== 'quiz') {
        return '';
    }
    if (!courseCanPublish && kind !== 'quiz') {
        return '';
    }
    let id = kind === 'quiz'
        ? String(parseInt(item.quiz_id, 10) || '')
        : String(item.resource_link_id || '').trim();
    if (kind === 'lti' && (parseInt(item.content_id, 10) || 0) > 0) {
        kind = 'lti-content';
        id = String(parseInt(item.content_id, 10));
    }
    const on = kind === 'quiz'
        ? quizItemIsPublished(item)
        : (kind === 'lti-content' ? ltiContentIsPublished(id) : legacyLtiPublishOn(item));
    const reason = publishBlockedReason(kind, id);
    const label = reason || (on ? 'Published. Click to unpublish.' : 'Unpublished. Click to publish.');
    const icon = on ? 'fa-check-circle publish-on' : 'fa-ban publish-off';
    const idAttr = escapeHtml(id).replace(/"/g, '&quot;');
    const labelAttr = escapeHtml(label).replace(/"/g, '&quot;');
    return `<button type="button" class="btn btn-icon publish-toggle-btn" data-publish-kind="${kind}" data-publish-id="${idAttr}" title="${labelAttr}" aria-label="${labelAttr}"><i class="fa ${icon}" aria-hidden="true"></i></button>`;
}

function refreshPublishButtons() {
    document.querySelectorAll('.publish-toggle-btn').forEach(function(btn) {
        const kind = btn.getAttribute('data-publish-kind') || '';
        const id = String(btn.getAttribute('data-publish-id') || '').trim();
        const on = kind === 'quiz'
            ? quizItemIsPublished({ quiz_id: id })
            : (kind === 'lti-content' ? ltiContentIsPublished(id) : legacyLtiPublishOn(id));
        const reason = publishBlockedReason(kind, id);
        const label = reason || (on ? 'Published. Click to unpublish.' : 'Unpublished. Click to publish.');
        btn.disabled = false;
        btn.title = label;
        btn.setAttribute('aria-label', label);
        const icon = btn.querySelector('i');
        if (icon) {
            icon.className = 'fa ' + (on ? 'fa-check-circle publish-on' : 'fa-ban publish-off');
        }
    });
}

function togglePublished(button) {
    const kind = button.getAttribute('data-publish-kind') || '';
    const id = String(button.getAttribute('data-publish-id') || '').trim();
    const reason = publishBlockedReason(kind, id);
    if (reason) {
        alert(reason);
        return;
    }
    const on = kind === 'quiz'
        ? quizItemIsPublished({ quiz_id: id })
        : (kind === 'lti-content' ? ltiContentIsPublished(id) : legacyLtiPublishOn(id));
    const next = !on;
    button.disabled = true;
    const data = {
        action: kind === 'quiz' ? 'publish-quiz' : 'publish-lti',
        published: next ? '1' : '0'
    };
    if (kind === 'quiz') {
        data.quiz_id = id;
    } else if (kind === 'lti-content') {
        data.content_id = id;
    } else {
        data.resource_link_id = id;
    }
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: data,
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success) {
                alert(result.error || 'Could not change publish.');
                refreshPublishButtons();
                return;
            }
            if (kind === 'quiz') {
                const quiz = quiz1ById(parseInt(id, 10));
                if (quiz) {
                    quiz.published = !!result.published;
                }
            } else if (kind === 'lti-content') {
                if (!ltiContentById[String(id)]) {
                    ltiContentById[String(id)] = {};
                }
                ltiContentById[String(id)].published = !!result.published;
            } else {
                courseLinkPublished[id] = !!result.published;
            }
            refreshPublishButtons();
        },
        error: function() {
            alert('Could not change publish.');
            refreshPublishButtons();
        }
    });
}

function ltiToolById(id) {
    const tid = parseInt(id, 10) || 0;
    if (!tid) {
        return null;
    }
    return (ltiTools || []).find(function(t) { return t.id === tid; }) || null;
}

function ltiItemIsProvisioned(item) {
    if (!item || itemEditorKind(item) !== 'lti') {
        return true;
    }
    if ((parseInt(item.content_id, 10) || 0) > 0) {
        return true;
    }
    return (parseInt(item.tool_deployment_id, 10) || 0) > 0;
}

function lessonLtiItemByResourceLinkId(id) {
    const want = String(id || '').trim();
    if (!want) {
        return null;
    }
    let found = null;
    (lessonsData.modules || []).forEach(function(mod) {
        (mod.items || []).forEach(function(item) {
            if (item && itemEditorKind(item) === 'lti' && String(item.resource_link_id || '').trim() === want) {
                found = item;
            }
        });
    });
    return found;
}

function legacyLtiPublishOn(itemOrId) {
    const item = (itemOrId && typeof itemOrId === 'object')
        ? itemOrId
        : lessonLtiItemByResourceLinkId(itemOrId);
    if (item && !ltiItemIsProvisioned(item)) {
        return false;
    }
    return ltiItemIsPublished(item || { resource_link_id: itemOrId });
}

function ltiItemIsLegacy(item) {
    if (!item) {
        return false;
    }
    if ((parseInt(item.content_id, 10) || 0) > 0) {
        return false;
    }
    return !!(parseInt(item.tool_deployment_id, 10) > 0 || item.launch || item.resource_link_id);
}

function ltiContentFieldsHtml(item) {
    const row = item && item.content_id ? ltiContentById[String(item.content_id)] : null;
    const selected = row ? (parseInt(row.tool_deployment_id, 10) || 0) : 0;
    const found = ltiToolById(selected);
    const manage = ltiToolsUrl
        ? `<div class="file-picker-summary"><a href="${escapeHtml(ltiToolsUrl)}" target="_blank" rel="noopener noreferrer">Manage tools</a></div>`
        : '';
    let missingOption = '';
    if (selected && !found) {
        missingOption = `<option value="${selected}" selected>${escapeHtml((item.title || ('Tool ' + selected)))} — missing from this course</option>`;
    }
    const options = (ltiTools || []).map(function(tool) {
        const version = tool.lti_version === '1.3' ? 'LTI 1.3' : (tool.lti_version === '1.1' ? 'LTI 1.1' : '');
        const label = escapeHtml(tool.title || ('Deployment ' + tool.id)) + (version ? ' (' + version + ')' : '');
        return `<option value="${tool.id}" ${tool.id === selected && found ? 'selected' : ''}>${label}</option>`;
    }).join('');
    const ready = !!(row && row.id);
    const disabled = ready ? '' : 'disabled';
    const rawTarget = String(row && row.target ? row.target : 'window').toLowerCase();
    const target = (rawTarget === 'embed' || rawTarget === 'inline') ? 'embed'
        : (rawTarget === 'iframe' || rawTarget === 'modal' ? 'iframe' : 'window');
    const namesOn = row ? !!row.send_name : false;
    const emailOn = row ? !!row.send_email : false;
    const gradeOn = row ? !!row.send_grade : false;
    const namesDisabled = !ready || (found && !found.send_name) ? 'disabled' : '';
    const emailDisabled = !ready || (found && !found.send_email) ? 'disabled' : '';
    const gradeDisabled = !ready || !(found && found.send_grade) ? 'disabled' : '';
    return `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}" placeholder="Defaults to the tool title">
            </div>
            <input type="hidden" id="edit-lti-content-id" value="${ready ? row.id : ''}">
            <div class="form-group">
                <label>Deployment:</label>
                <select id="edit-lti-tool" onfocus="rememberLtiTool()" onchange="onLtiToolPicked()">
                    <option value="">Choose a deployment…</option>
                    ${missingOption}
                    ${options}
                </select>
                ${manage}
            </div>
            <div class="form-group">
                <label>Launch URL:</label>
                <input type="text" id="edit-lti-launch" ${disabled} value="${escapeHtml(row ? row.launch_url : '')}" onchange="patchLtiContent()">
            </div>
            <div id="edit-lti-claims" ${ready ? '' : 'style="display:none"'}>
            <div class="form-group">
                <label>Privacy:</label>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-name" ${namesOn ? 'checked' : ''} ${namesDisabled} onchange="patchLtiContent()"> Send user names to the external tool</label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-email" ${emailOn ? 'checked' : ''} ${emailDisabled} onchange="patchLtiContent()"> Send email addresses to the external tool</label>
                </div>
            </div>
            <div class="form-group">
                <label>Grades:</label>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-grade" ${gradeOn ? 'checked' : ''} ${gradeDisabled} onchange="patchLtiContent()"> Allow this tool to return a grade</label>
                </div>
            </div>
            </div>
            <div class="form-group">
                <label>Open:</label>
                <div class="form-group-radios">
                    <label><input type="radio" name="edit-lti-open" value="iframe" ${target === 'iframe' ? 'checked' : ''} ${disabled} onchange="patchLtiContent()"> Modal</label>
                    <label><input type="radio" name="edit-lti-open" value="window" ${target === 'window' ? 'checked' : ''} ${disabled} onchange="patchLtiContent()"> New window</label>
                    <label><input type="radio" name="edit-lti-open" value="embed" ${target === 'embed' ? 'checked' : ''} ${disabled} onchange="patchLtiContent()"> Embedded inline</label>
                </div>
            </div>
            ${dueDateFieldHtml(
                dueValueForEditor(item, row && row.link_id ? (row.due || '') : '', !!(row && row.published)),
                {content_id: row && row.link_id ? row.id : 0, published: (row && row.published && row.link_id) ? 1 : 0}
            )}
            ${ready ? `<p class="help-block">Resource link: ${escapeHtml(row.resource_link_id || '')}</p>` : '<p class="help-block">Pick a deployment to enable launching.</p>'}
    `;
}

function ltiPickerFieldsHtml(item) {
    if ((parseInt(item && item.content_id, 10) || 0) > 0) {
        return ltiContentFieldsHtml(item);
    }
    const selected = parseInt(item.tool_deployment_id, 10) || 0;
    const found = ltiToolById(selected);
    const manage = ltiToolsUrl
        ? `<div class="file-picker-summary"><a href="${escapeHtml(ltiToolsUrl)}" target="_blank" rel="noopener noreferrer">Manage tools</a></div>`
        : '';
    let missingNote = '';
    let missingOption = '';
    if (selected && !found) {
        const missingLabel = escapeHtml((item.title || ('Tool ' + selected))) + ' — missing from this course';
        missingOption = `<option value="${selected}" selected>${missingLabel}</option>`;
        missingNote = `<p class="help-block">This lesson still points at a deployment that is not in this course or does not have a resource link launch. Students do not see it. Pick another deployment or delete the item.</p>`;
    }
    let legacy = '';
    if (!selected) {
        legacy = `<p class="help-block">Not deployed. Save a title and launch URL now. Choose a deployment when you want this link to launch.</p>`;
    }
    let picker;
    if ((!ltiTools || !ltiTools.length) && !selected) {
        picker = `<p class="help-block">Not deployed. Save a title and launch URL now.</p>
            <p>No deployments with a resource link in this course yet. <a href="${escapeHtml(ltiToolsUrl)}" target="_blank" rel="noopener noreferrer">Add a tool</a> when you want to deploy this link.</p>
            <input type="hidden" id="edit-lti-tool" value="">`;
    } else {
        const options = (ltiTools || []).map(function(tool) {
            const version = tool.lti_version === '1.3' ? 'LTI 1.3' : (tool.lti_version === '1.1' ? 'LTI 1.1' : '');
            const label = escapeHtml(tool.title || ('Deployment ' + tool.id)) + (version ? ' (' + version + ')' : '');
            return `<option value="${tool.id}" ${tool.id === selected && found ? 'selected' : ''}>${label}</option>`;
        }).join('');
        picker = `
            <div class="form-group">
                <label>Deployment:</label>
                <select id="edit-lti-tool" onfocus="rememberLtiTool()" onchange="onLtiToolPicked()">
                    <option value="">Choose a deployment…</option>
                    ${missingOption}
                    ${options}
                </select>
                ${missingNote}
                ${legacy}
                ${manage}
            </div>
        `;
    }
    const keepLaunch = item.launch ? 'data-keep="1"' : '';
    const openRaw = String(item.target || '').toLowerCase();
    const openChoice = (openRaw === 'frame' || openRaw === '_self' || openRaw === 'self') ? '_self'
        : (openRaw === 'embed' || openRaw === 'inline' ? 'embed'
        : (openRaw === 'modal' || openRaw === 'iframe' ? 'modal' : '_blank'));
    const namesOn = ltiPrivacyChecked(item, 'send_name', found);
    const emailOn = ltiPrivacyChecked(item, 'send_email', found);
    const gradeAllowed = !!(found && found.send_grade);
    const gradeOn = gradeAllowed && ltiPrivacyChecked(item, 'send_grade', found);
    const namesDisabled = found && !found.send_name ? 'disabled' : '';
    const emailDisabled = found && !found.send_email ? 'disabled' : '';
    const gradeDisabled = gradeAllowed ? '' : 'disabled';
    const gradeNote = gradeAllowed ? '' : '<p class="help-block">This deployment is not allowed to return grades.</p>';
    const dueRlid = String(item.resource_link_id || '').trim();
    const dueHasLink = !!(dueRlid && courseLinkDue && Object.prototype.hasOwnProperty.call(courseLinkDue, dueRlid));
    const duePublished = !!(dueHasLink && courseLinkPublished && courseLinkPublished[dueRlid]);
    const dueShown = dueValueForEditor(item, dueHasLink ? (courseLinkDue[dueRlid] || '') : '', duePublished);
    return `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}" placeholder="Defaults to the tool title">
            </div>
            <div class="form-group">
                <label>Resource Link ID:</label>
                <input type="text" id="edit-resource-link-id" value="${escapeHtml(item.resource_link_id || '')}" placeholder="Leave blank to generate from the title">
            </div>
            ${picker}
            <div class="form-group">
                <label>Launch URL:</label>
                <input type="text" id="edit-lti-launch" ${keepLaunch} value="${escapeHtml(item.launch || '')}" placeholder="Filled from the tool when this link has no URL yet">
            </div>
            <div id="edit-lti-claims" ${selected ? '' : 'style="display:none"'}>
            <div class="form-group">
                <label>Privacy:</label>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-name" ${namesOn ? 'checked' : ''} ${namesDisabled}> Send user names to the external tool</label>
                </div>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-email" ${emailOn ? 'checked' : ''} ${emailDisabled}> Send email addresses to the external tool</label>
                </div>
            </div>
            <div class="form-group">
                <label>Grades:</label>
                <div class="checkbox">
                    <label><input type="checkbox" id="edit-lti-send-grade" ${gradeOn ? 'checked' : ''} ${gradeDisabled}> Allow this tool to return a grade</label>
                </div>
                ${gradeNote}
            </div>
            </div>
            <div class="form-group">
                <label>Open:</label>
                <div class="form-group-radios">
                    <label><input type="radio" name="edit-lti-open" value="_self" ${openChoice === '_self' ? 'checked' : ''}> Same page</label>
                    <label><input type="radio" name="edit-lti-open" value="_blank" ${openChoice === '_blank' ? 'checked' : ''}> New page</label>
                    <label><input type="radio" name="edit-lti-open" value="modal" ${openChoice === 'modal' ? 'checked' : ''}> Modal</label>
                    <label><input type="radio" name="edit-lti-open" value="embed" ${openChoice === 'embed' ? 'checked' : ''}> Embedded inline</label>
                </div>
            </div>
            ${dueDateFieldHtml(dueShown, {resource_link_id: duePublished ? dueRlid : '', published: duePublished ? 1 : 0})}
    `;
}

function applyLtiOpenTarget(item) {
    const picked = document.querySelector('input[name="edit-lti-open"]:checked');
    item.target = picked ? picked.value : '_blank';
}

function ltiPrivacyChecked(item, key, tool) {
    if (item[key] === true) {
        return !(tool && !tool[key]);
    }
    if (item[key] === false) {
        return false;
    }
    if (tool) {
        return !!tool[key];
    }
    return !!(item.launch && !item.tool_deployment_id);
}

function rememberContent(content) {
    if (!content || !content.id) {
        return;
    }
    ltiContentById[String(content.id)] = content;
}

function applyContentToForm(content, replaceTitle) {
    rememberContent(content);
    const hidden = document.getElementById('edit-lti-content-id');
    if (hidden) {
        hidden.value = String(content.id);
    }
    const titleEl = document.getElementById('edit-title');
    if (titleEl && content.title && (replaceTitle || !titleEl.value.trim())) {
        titleEl.value = content.title;
    }
    const launchEl = document.getElementById('edit-lti-launch');
    if (launchEl) {
        launchEl.disabled = false;
        launchEl.value = content.launch_url || '';
    }
    const found = ltiToolById(content.tool_deployment_id);
    [['edit-lti-send-name', 'send_name'], ['edit-lti-send-email', 'send_email'], ['edit-lti-send-grade', 'send_grade']].forEach(function(pair) {
        const el = document.getElementById(pair[0]);
        if (!el) {
            return;
        }
        const allowed = !!(found && found[pair[1]]);
        el.disabled = !allowed;
        el.checked = !!content[pair[1]];
    });
    document.querySelectorAll('input[name="edit-lti-open"]').forEach(function(el) {
        el.disabled = false;
        el.checked = el.value === (content.target || 'window');
    });
    showLtiClaims(true);
}

function ltiPlaceError(xhr, fallback) {
    try {
        const body = JSON.parse(xhr && xhr.responseText ? xhr.responseText : '');
        if (body && body.error) {
            return body.error;
        }
    } catch (e) {}
    return fallback;
}

function editorResourceLinkId() {
    const field = document.getElementById('edit-resource-link-id');
    if (field && field.value.trim()) {
        return field.value.trim();
    }
    const item = typeof currentEditorItem === 'function' ? currentEditorItem() : null;
    return item && item.resource_link_id ? String(item.resource_link_id).trim() : '';
}

function placeLtiContent(done, messageId) {
    const id = parseInt($('#edit-lti-tool').val(), 10) || 0;
    if (!id) {
        return;
    }
    const titleEl = document.getElementById('edit-title');
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: {
            action: 'place-lti',
            tool_deployment_id: id,
            message_id: messageId || '',
            title: titleEl ? titleEl.value.trim() : '',
            resource_link_id: editorResourceLinkId()
        },
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success || !result.content) {
                alert(result.error || 'Could not place that tool.');
                return;
            }
            rememberContent(result.content);
            if (typeof done === 'function') {
                done(result.content);
                return;
            }
            applyContentToForm(result.content);
        },
        error: function(xhr) {
            alert(ltiPlaceError(xhr, 'Could not place that tool.'));
        }
    });
}

function patchLtiContent() {
    const contentId = parseInt($('#edit-lti-content-id').val(), 10) || 0;
    if (!contentId) {
        return;
    }
    const launchEl = document.getElementById('edit-lti-launch');
    const targetEl = document.querySelector('input[name="edit-lti-open"]:checked');
    const nameEl = document.getElementById('edit-lti-send-name');
    const emailEl = document.getElementById('edit-lti-send-email');
    const gradeEl = document.getElementById('edit-lti-send-grade');
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: {
            action: 'patch-lti',
            content_id: contentId,
            launch_url: launchEl ? launchEl.value.trim() : '',
            target: targetEl ? targetEl.value : 'window',
            send_name: nameEl && nameEl.checked ? '1' : '0',
            send_email: emailEl && emailEl.checked ? '1' : '0',
            send_grade: gradeEl && gradeEl.checked ? '1' : '0'
        },
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success || !result.content) {
                alert(result.error || 'Could not update that launch.');
                return;
            }
            rememberContent(result.content);
        },
        error: function() {
            alert('Could not update that launch.');
        }
    });
}

var ltiToolCommitted = '';
var ltiPlaceState = null;

function rememberLtiTool() {
    const el = document.getElementById('edit-lti-tool');
    ltiToolCommitted = el ? el.value : '';
}

function restoreLtiTool() {
    const el = document.getElementById('edit-lti-tool');
    if (el) {
        el.value = ltiToolCommitted;
    }
}

function onLtiToolPicked() {
    const pickedId = parseInt($('#edit-lti-tool').val(), 10) || 0;
    const picked = ltiToolById(pickedId);
    if (picked && picked.lti_version === '1.3') {
        openLtiPlacementModal(picked);
        return;
    }
    if (document.getElementById('edit-lti-content-id')) {
        placeLtiContent();
        return;
    }
    const item = currentEditorItem();
    const alreadyDeployed = (parseInt(item.tool_deployment_id, 10) || 0) > 0;
    const id = parseInt($('#edit-lti-tool').val(), 10) || 0;
    if (!alreadyDeployed) {
        if (!id) {
            showLtiClaims(false);
            return;
        }
        const launchEl = document.getElementById('edit-lti-launch');
        const keptLaunch = launchEl ? launchEl.value.trim() : '';
        placeLtiContent(function(content) {
            harvestItemFormDraft(item);
            if ($('#edit-item-icon').length) {
                applyPickedIcon(item, '#edit-item-icon');
            }
            item.type = 'lti';
            item.content_id = content.id;
            delete item.tool_deployment_id;
            delete item.launch;
            delete item.target;
            delete item.send_name;
            delete item.send_email;
            delete item.send_grade;
            delete item.resource_link_id;
            delete item.custom;
            if (!item.title && content.title) {
                item.title = content.title;
            }
            updateItemFormFields(item);
            if (keptLaunch) {
                const placedLaunch = document.getElementById('edit-lti-launch');
                if (placedLaunch) {
                    placedLaunch.value = keptLaunch;
                    patchLtiContent();
                }
            }
        });
        return;
    }
    const tool = ltiToolById(id);
    const titleEl = document.getElementById('edit-title');
    if (tool && titleEl && !titleEl.value.trim()) {
        titleEl.value = tool.title;
    }
    const launchEl = document.getElementById('edit-lti-launch');
    if (tool && launchEl && launchEl.getAttribute('data-keep') !== '1') {
        launchEl.value = tool.launch || '';
    }
    showLtiClaims(!!tool);
    [['edit-lti-send-name', 'send_name'], ['edit-lti-send-email', 'send_email'], ['edit-lti-send-grade', 'send_grade']].forEach(function(pair) {
        const el = document.getElementById(pair[0]);
        if (!el) {
            return;
        }
        const allowed = !!(tool && tool[pair[1]]);
        el.disabled = !!(tool && !allowed);
        el.checked = allowed;
    });
}

function showLtiClaims(show) {
    const claims = document.getElementById('edit-lti-claims');
    if (claims) {
        claims.style.display = show ? '' : 'none';
    }
}

function adoptPlacedContent(content, replaceTitle) {
    const item = currentEditorItem();
    if (item && content.title && (replaceTitle || !item.title)) {
        item.title = content.title;
    }
    if (document.getElementById('edit-lti-content-id')) {
        applyContentToForm(content, replaceTitle);
        return;
    }
    if (!item) {
        return;
    }
    harvestItemFormDraft(item);
    if ($('#edit-item-icon').length) {
        applyPickedIcon(item, '#edit-item-icon');
    }
    item.type = 'lti';
    item.content_id = content.id;
    delete item.tool_deployment_id;
    delete item.launch;
    delete item.target;
    delete item.send_name;
    delete item.send_email;
    delete item.send_grade;
    delete item.resource_link_id;
    delete item.custom;
    if (content.title && (replaceTitle || !item.title)) {
        item.title = content.title;
    }
    updateItemFormFields(item);
}

function openLtiPlacementModal(tool) {
    ltiPlaceState = { tool: tool, jwt: '' };
    const panel = document.getElementById('lti-place-panel');
    if (panel) {
        panel.classList.remove('lti-place-wide');
    }
    const title = document.getElementById('lti-place-title');
    if (title) {
        title.textContent = tool.title || 'Place tool';
    }
    showLtiPlacementChoices(tool, '');
    $('#lti-place-modal').show();
}

function showLtiPlacementChoices(tool, note) {
    const body = document.getElementById('lti-place-body');
    const panel = document.getElementById('lti-place-panel');
    if (panel) {
        panel.classList.remove('lti-place-wide');
    }
    if (!body) {
        return;
    }
    const placements = (tool && tool.placements) || [];
    const noteHtml = note ? `<p class="help-block">${escapeHtml(note)}</p>` : '';
    if (!placements.length) {
        body.innerHTML = noteHtml + '<p>This deployment has no lesson placement.</p>';
        return;
    }
    const buttons = placements.map(function(choice) {
        const detail = choice.detail ? `<span class="help-block">${escapeHtml(choice.detail)}</span>` : '';
        const search = choice.action === 'select'
            ? ' <i class="fa fa-search lti-place-search" aria-hidden="true"></i>'
            : '';
        return `<button type="button" class="btn btn-default lti-place-choice" data-message-id="${choice.message_id}" data-action="${escapeHtml(choice.action)}" title="${escapeHtml(choice.launch || '')}">${escapeHtml(choice.label || 'Place')}${search}</button>${detail}`;
    }).join('');
    body.innerHTML = noteHtml + '<p>Choose how this tool is added to the lesson.</p>' + buttons;
    body.querySelectorAll('.lti-place-choice').forEach(function(button) {
        button.addEventListener('click', function() {
            const messageId = parseInt(button.getAttribute('data-message-id'), 10) || 0;
            if (button.getAttribute('data-action') === 'select') {
                startLtiDeepLink(messageId);
                return;
            }
            installLtiPlacement(messageId);
        });
    });
}

function closeLtiPlacementModal(placed) {
    $('#lti-place-modal').hide();
    const frame = document.getElementById('lti-place-frame');
    if (frame) {
        frame.src = 'about:blank';
    }
    const panel = document.getElementById('lti-place-panel');
    if (panel) {
        panel.classList.remove('lti-place-wide');
    }
    if (!placed) {
        restoreLtiTool();
    }
    ltiPlaceState = null;
}

function installLtiPlacement(messageId) {
    placeLtiContent(function(content) {
        adoptPlacedContent(content, true);
        ltiToolCommitted = String(content.tool_deployment_id || '');
        closeLtiPlacementModal(true);
    }, messageId);
}

function startLtiDeepLink(messageId) {
    const tool = ltiPlaceState && ltiPlaceState.tool;
    if (!tool) {
        return;
    }
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: {
            action: 'deep-link-lti',
            tool_deployment_id: tool.id,
            message_id: messageId
        },
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success || !result.endpoint) {
                showLtiPlacementChoices(tool, result.error || 'Could not open that deep link.');
                return;
            }
            showLtiDeepLinkFrame(result.endpoint, result.parameters || {});
        },
        error: function() {
            showLtiPlacementChoices(tool, 'Could not open that deep link.');
        }
    });
}

function showLtiDeepLinkFrame(endpoint, parameters) {
    const body = document.getElementById('lti-place-body');
    const panel = document.getElementById('lti-place-panel');
    if (panel) {
        panel.classList.add('lti-place-wide');
    }
    if (!body) {
        return;
    }
    body.innerHTML = '<iframe name="tsugi_lesson_deep_link" id="lti-place-frame" title="Select an item" src="about:blank"></iframe>';
    const form = document.createElement('form');
    form.method = 'post';
    form.action = endpoint;
    form.target = 'tsugi_lesson_deep_link';
    Object.keys(parameters).forEach(function(key) {
        const input = document.createElement('input');
        input.type = 'hidden';
        input.name = key;
        input.value = parameters[key] == null ? '' : String(parameters[key]);
        form.appendChild(input);
    });
    document.body.appendChild(form);
    form.submit();
    form.remove();
}

function showLtiReturnItems(items) {
    const body = document.getElementById('lti-place-body');
    const panel = document.getElementById('lti-place-panel');
    if (panel) {
        panel.classList.remove('lti-place-wide');
    }
    if (!body) {
        return;
    }
    const buttons = (items || []).map(function(item, index) {
        const label = item.title || item.url || 'Item';
        return `<button type="button" class="btn btn-default lti-place-choice" data-item="${index}">${escapeHtml(label)}</button>`;
    }).join('');
    body.innerHTML = '<p>Choose the item to place in the lesson.</p>' + buttons;
    body.querySelectorAll('.lti-place-choice').forEach(function(button) {
        button.addEventListener('click', function() {
            placeDeepLinkReturn(button.getAttribute('data-item'));
        });
    });
}

function placeDeepLinkReturn(itemIndex) {
    const state = ltiPlaceState;
    if (!state || !state.jwt || !state.tool) {
        return;
    }
    const titleEl = document.getElementById('edit-title');
    const data = {
        action: 'place-deep-link',
        tool_deployment_id: state.tool.id,
        jwt: state.jwt,
        title: titleEl ? titleEl.value.trim() : '',
        resource_link_id: editorResourceLinkId()
    };
    if (itemIndex !== undefined && itemIndex !== null && itemIndex !== '') {
        data.item = String(itemIndex);
    }
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: data,
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result.success) {
                showLtiPlacementChoices(state.tool, result.error || 'Could not place that item.');
                return;
            }
            if (result.choose && result.items) {
                showLtiReturnItems(result.items);
                return;
            }
            if (!result.content) {
                showLtiPlacementChoices(state.tool, 'Could not place that item.');
                return;
            }
            rememberContent(result.content);
            adoptPlacedContent(result.content, true);
            ltiToolCommitted = String(result.content.tool_deployment_id || '');
            closeLtiPlacementModal(true);
        },
        error: function(xhr) {
            showLtiPlacementChoices(state.tool, ltiPlaceError(xhr, 'Could not place that item.'));
        }
    });
}

window.addEventListener('message', function(event) {
    if (!ltiPlaceState) {
        return;
    }
    const message = event.data;
    if (!message || typeof message !== 'object') {
        return;
    }
    if (message.subject === 'org.imsglobal.lti.close') {
        showLtiPlacementChoices(ltiPlaceState.tool, '');
        return;
    }
    if (event.origin !== window.location.origin) {
        return;
    }
    if (message.subject === 'org.tsugi.lti.deep_linking_error') {
        showLtiPlacementChoices(ltiPlaceState.tool, message.message || 'The deep link return could not be checked.');
        return;
    }
    if (message.subject !== 'org.tsugi.lti.deep_linking_response' || !message.jwt) {
        return;
    }
    ltiPlaceState.jwt = message.jwt;
    placeDeepLinkReturn(null);
});

function ltiClaimsVisible() {
    const claims = document.getElementById('edit-lti-claims');
    return !!(claims && claims.style.display !== 'none');
}

function onQuizPicked() {
    const id = parseInt($('#edit-quiz-id').val(), 10) || 0;
    const q = quiz1ById(id);
    const titleEl = document.getElementById('edit-title');
    if (q && titleEl && !titleEl.value.trim()) {
        titleEl.value = q.title;
    }
    const dueEl = document.getElementById('edit-due-date');
    if (!dueEl) {
        return;
    }
    const published = !!(q && q.published);
    const linkDue = (q && q.link_id && typeof q.due === 'string') ? q.due : '';
    dueEl.value = dueValueForEditor(currentEditorItem(), linkDue, published);
    dueEl.setAttribute('data-due', JSON.stringify({
        quiz_id: (q && q.link_id) ? id : 0,
        published: published ? 1 : 0
    }));
}

function pagePickerFieldsHtml(item) {
    const selected = parseInt(item.page_id, 10) || 0;
    const manage = pagesHomeUrl
        ? `<div class="file-picker-summary"><a href="${escapeHtml(pagesHomeUrl)}" target="_blank" rel="noopener noreferrer">Manage pages</a></div>`
        : '';
    return `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}" placeholder="Defaults to the page title">
            </div>
            <div class="form-group">
                <label>Page:</label>
                <select id="edit-page-id">
                    <option value="">Loading pages…</option>
                </select>
                <div id="page-picker-summary" class="file-picker-summary">${manage}</div>
            </div>
    `;
}

function onPagePicked() {
    const id = parseInt($('#edit-page-id').val(), 10);
    const p = pageById(id);
    const titleEl = document.getElementById('edit-title');
    if (p && titleEl && !titleEl.value.trim()) {
        titleEl.value = p.title;
    }
}

function webLinkSubtypeSelectHtml(subtype) {
    const options = [
        ['reference', 'Reference'],
        ['video', 'Video'],
        ['slides', 'Slides'],
        ['assignment', 'Assignment'],
        ['solution', 'Solution']
    ];
    const known = options.some(function(opt) { return opt[0] === subtype; });
    const extraEscaped = (!known && subtype) ? escapeHtml(subtype).replace(/"/g, '&quot;') : '';
    const extra = extraEscaped
        ? `<option value="${extraEscaped}" selected>${extraEscaped}</option>`
        : '';
    return `
            <div class="form-group">
                <label>Subtype:</label>
                <select id="edit-link-subtype" onchange="updateItemForm()">
                    ${options.map(function(opt) {
                        return `<option value="${opt[0]}" ${subtype === opt[0] ? 'selected' : ''}>${opt[1]}</option>`;
                    }).join('')}
                    ${extra}
                </select>
            </div>
    `;
}

// Migrate FCPX to reference for video items
function migrateFCPXToReference() {
    if (!lessonsData.modules || !Array.isArray(lessonsData.modules)) {
        return;
    }
    
    lessonsData.modules.forEach(module => {
        if (module.items && Array.isArray(module.items)) {
            module.items.forEach(item => {
                if ((item.type === 'video' || item.subtype === 'video') && item.FCPX && !item.reference) {
                    item.reference = item.FCPX;
                    delete item.FCPX;
                }
            });
        }
    });
}

// Initialize
$(document).ready(function() {
    rememberSavedLtiLinks();
    rememberSavedQuizIds();
    migrateFCPXToReference();
    loadCoursePages().catch(function() {});
    renderModules();
    setupSortable();
    authorWatchPlace();

    var importFile = document.getElementById('lessons-import-file');
    if (importFile) {
        importFile.addEventListener('change', function() {
            if (!this.files || !this.files.length) return;
            var warn = hasChanges
                ? 'You have unsaved changes. Loading this file will replace the editor contents. Continue?'
                : 'Load this file into the editor? You will need to Save Changes to store it.';
            if (!confirm(warn)) {
                this.value = '';
                return;
            }
            var file = this.files[0];
            var input = this;
            var reader = new FileReader();
            reader.onload = function(ev) {
                var parsed;
                try {
                    parsed = JSON.parse(ev.target.result);
                } catch (err) {
                    alert('Invalid JSON: ' + (err && err.message ? err.message : 'could not parse file'));
                    input.value = '';
                    return;
                }
                if (!parsed || typeof parsed !== 'object' || Array.isArray(parsed)) {
                    alert('lessons.json must be a JSON object.');
                    input.value = '';
                    return;
                }
                if (!parsed.modules || !Array.isArray(parsed.modules)) {
                    alert('lessons.json must have a modules array.');
                    input.value = '';
                    return;
                }
                lessonsData = parsed;
                migrateFCPXToReference();
                var titleEl = document.querySelector('.lesson-author-header h1');
                if (titleEl) {
                    titleEl.textContent = lessonsData.title || 'Untitled';
                }
                renderModules();
                setupSortable();
                markChanged();
                input.value = '';
            };
            reader.onerror = function() {
                alert('Could not read that file.');
                input.value = '';
            };
            reader.readAsText(file);
        });
    }
    
    // Track changes
    $(document).on('input change', 'input, textarea, select', function() {
        if (this.id === 'catalog-search') {
            return;
        }
        markChanged();
    });
    
    // Event delegation for edit/delete buttons (so they work after reordering)
    $(document).on('click', '.publish-toggle-btn', function(event) {
        event.preventDefault();
        togglePublished(this);
    });

    $(document).on('click', '.edit-item-btn', function() {
        editItemFromButton(this);
    });
    
    $(document).on('click', '.delete-item-btn', function() {
        deleteItemFromButton(this);
    });

    $(document).on('change', 'input[name="edit-href-source"]', function() {
        updateWebLinkSourceRows();
    });

    $(document).on('click', '#edit-href-pick', function() {
        if (typeof tsugiOpenLinkPicker === 'function') {
            tsugiOpenLinkPicker(applyWebLinkPick);
        }
    });

    $(document).on('click', '#edit-catalog-open', function() {
        openCatalogSearch();
    });
    
    // Warn before leaving with unsaved changes
    $(window).on('beforeunload', function() {
        if (hasChanges) {
            return 'You have unsaved changes. Are you sure you want to leave?';
        }
    });
});

function markChanged() {
    if (!hasChanges) {
        hasChanges = true;
        $('#save-bar').removeClass('hidden');
        refreshPublishButtons();
    }
}

// Loading overlay functions
function showLoading() {
    $('#loading-overlay').addClass('active').attr('aria-busy', 'true');
    // Disable sortable during update (if they exist)
    try {
        if ($('#modules-container').hasClass('ui-sortable')) {
            $('#modules-container').sortable('disable');
        }
        $('.items-list').each(function() {
            if ($(this).hasClass('ui-sortable')) {
                $(this).sortable('disable');
            }
        });
    } catch (e) {
        // Sortable might not be initialized yet, ignore
    }
}

function hideLoading() {
    $('#loading-overlay').removeClass('active').attr('aria-busy', 'false');
    // Sortable will be re-initialized by setupSortable() after renderModules()
    // So we don't need to re-enable here
}

/**
 * Rebuilds the entire lessonsData structure from the current DOM state.
 * This is the single source of truth - DOM is authoritative during drag operations.
 */
function rebuildLessonsDataFromDOM() {
    const newModules = [];
    
    // Rebuild modules array from DOM order
    $('#modules-container .module-container').each(function(moduleIndex) {
        const $module = $(this);
        const oldModuleIndex = parseInt($module.attr('data-module-index'));
        
        // Get the module data from lessonsData (preserve all properties)
        const module = oldModuleIndex !== undefined && !isNaN(oldModuleIndex) && 
                      lessonsData.modules[oldModuleIndex] 
            ? JSON.parse(JSON.stringify(lessonsData.modules[oldModuleIndex]))
            : {
                title: 'Untitled Module',
                anchor: '',
                icon: '',
                description: '',
                items: []
            };
        
        // Update module index in DOM
        $module.attr('data-module-index', moduleIndex);
        
        // Rebuild items array from DOM order
        const items = [];
        const $itemsList = $module.find('.items-list');
        
        $itemsList.find('.item').each(function(itemIndex) {
            const $item = $(this);
            
            // Get item from stored item-object (most reliable)
            let item = $item.data('item-object');
            
            // If not found, try to get from current data attributes
            if (!item) {
                const itemModuleIndex = parseInt($item.attr('data-module-index'));
                const oldItemIndex = parseInt($item.attr('data-item-index'));
                
                if (itemModuleIndex !== undefined && !isNaN(itemModuleIndex) && 
                    oldItemIndex !== undefined && !isNaN(oldItemIndex) &&
                    lessonsData.modules[itemModuleIndex] &&
                    lessonsData.modules[itemModuleIndex].items &&
                    lessonsData.modules[itemModuleIndex].items[oldItemIndex]) {
                    item = JSON.parse(JSON.stringify(lessonsData.modules[itemModuleIndex].items[oldItemIndex]));
                }
            }
            
            // If still no item, create a default one (shouldn't happen, but safety)
            if (!item) {
                item = {
                    type: 'heading',
                    title: 'Untitled Item'
                };
            }
            
            // Store item object on DOM element for future use
            $item.data('item-object', item);
            
            // Update data attributes
            $item.attr('data-module-index', moduleIndex);
            $item.attr('data-item-index', itemIndex);
            
            items.push(item);
        });
        
        module.items = items;
        newModules.push(module);
    });
    
    // Update lessonsData with rebuilt structure
    lessonsData.modules = newModules;
}

/**
 * Unified function to sync data from DOM and re-render.
 * This ensures data consistency - DOM is source of truth, then we rebuild data and re-render.
 */
function syncDataAndRender() {
    showLoading();
    
    // Use setTimeout to allow DOM to settle after drag operation
    setTimeout(function() {
        try {
            // Rebuild data structure from DOM (DOM is source of truth)
            rebuildLessonsDataFromDOM();
            
            // Re-render everything from the updated data
            renderModules();
            
            // Mark that changes were made
            markChanged();
        } catch (error) {
            console.error('Error syncing data and rendering:', error);
            alert('An error occurred while updating. Please refresh the page.');
        } finally {
            hideLoading();
        }
    }, 50); // Small delay to ensure DOM is settled
}

function authorFoldPrefix() {
    return 'tsugi-author:' + (window.location.pathname || '');
}

function authorPlaceKey() {
    return authorFoldPrefix() + ':place';
}

function authorModuleId(module, moduleIndex) {
    const anchor = module && module.anchor ? String(module.anchor).trim() : '';
    return anchor !== '' ? anchor : ('n' + moduleIndex);
}

function authorModuleFoldKey(module, moduleIndex) {
    return authorFoldPrefix() + ':m:' + authorModuleId(module, moduleIndex);
}

function authorHeaderFoldKey(module, moduleIndex, headerOrdinal) {
    return authorFoldPrefix() + ':h:' + authorModuleId(module, moduleIndex) + '|' + headerOrdinal;
}

function authorAttr(value) {
    return escapeHtml(value).replace(/"/g, '&quot;');
}

function authorFoldIsShut(key) {
    try {
        return localStorage.getItem(key) === '0';
    } catch (e) {
        return false;
    }
}

function authorFoldStore(key, open) {
    if (!key) return;
    try {
        if (open) localStorage.removeItem(key);
        else localStorage.setItem(key, '0');
    } catch (e) {}
}

function authorForgetFoldKeys() {
    const prefix = authorFoldPrefix() + ':';
    const place = authorPlaceKey();
    const drop = [];
    try {
        for (let i = 0; i < localStorage.length; i++) {
            const key = localStorage.key(i);
            if (key && key.indexOf(prefix) === 0 && key !== place) drop.push(key);
        }
        drop.forEach(function(key) { localStorage.removeItem(key); });
    } catch (e) {}
}

function setAuthorFolds(open) {
    if (open) {
        authorForgetFoldKeys();
    } else {
        document.querySelectorAll('.expand-toggle, .header-toggle').forEach(function(btn) {
            authorFoldStore(btn.getAttribute('data-fold-key'), false);
        });
    }
    renderModules();
    authorSavePlace();
}

var authorPlaceReady = false;
var authorPlaceRestoring = false;
var authorPlaceTimer = 0;

function authorModuleAtCenter() {
    var root = document.getElementById('modules-container');
    if (!root) return null;
    var nav = document.getElementById('tsugi_main_nav_bar');
    var navH = nav && nav.offsetHeight ? nav.offsetHeight : 0;
    var y = Math.max(navH + 8, Math.min(window.innerHeight - 8, window.innerHeight / 2));
    var x = Math.max(8, Math.min(window.innerWidth - 8, window.innerWidth / 2));
    var el = document.elementFromPoint(x, y);
    var mod = el && el.closest ? el.closest('.module-container') : null;
    if (mod && root.contains(mod)) return mod;
    var centerDoc = window.scrollY + (window.innerHeight / 2);
    var mods = root.querySelectorAll('.module-container');
    for (var i = 0; i < mods.length; i++) {
        var top = mods[i].getBoundingClientRect().top + window.scrollY;
        if (centerDoc >= top && centerDoc <= top + mods[i].offsetHeight) return mods[i];
    }
    return null;
}

function authorSavePlace() {
    if (!authorPlaceReady || authorPlaceRestoring) return;
    var mod = authorModuleAtCenter();
    if (!mod) return;
    var top = mod.getBoundingClientRect().top + window.scrollY;
    var place = {
        anchor: mod.getAttribute('data-anchor') || mod.id,
        center: Math.round((window.scrollY + (window.innerHeight / 2)) - top)
    };
    try { localStorage.setItem(authorPlaceKey(), JSON.stringify(place)); } catch (err) {}
}

function authorRestorePlace() {
    var raw = null;
    try { raw = localStorage.getItem(authorPlaceKey()); } catch (err) { return false; }
    if (!raw) return false;
    var place = null;
    try { place = JSON.parse(raw); } catch (err2) { return false; }
    if (!place || !place.anchor) return false;
    var mods = document.querySelectorAll('#modules-container .module-container');
    var mod = null;
    for (var i = 0; i < mods.length; i++) {
        if ((mods[i].getAttribute('data-anchor') || mods[i].id) === place.anchor) {
            mod = mods[i];
            break;
        }
    }
    if (!mod) return false;
    var top = mod.getBoundingClientRect().top + window.scrollY;
    var y = top + (place.center || 0) - (window.innerHeight / 2);
    authorPlaceRestoring = true;
    window.scrollTo(0, Math.max(0, y));
    window.setTimeout(function() { authorPlaceRestoring = false; }, 80);
    return true;
}

function authorWatchPlace() {
    if (authorWatchPlace.started) return;
    authorWatchPlace.started = true;
    if ('scrollRestoration' in history) history.scrollRestoration = 'manual';
    window.addEventListener('scroll', function() {
        if (authorPlaceRestoring || !authorPlaceReady) return;
        if (authorPlaceTimer) window.clearTimeout(authorPlaceTimer);
        authorPlaceTimer = window.setTimeout(authorSavePlace, 120);
    }, { passive: true });
    window.addEventListener('pagehide', authorSavePlace);
    document.addEventListener('visibilitychange', function() {
        if (document.visibilityState === 'hidden') authorSavePlace();
    });
    function finish(arm) {
        authorRestorePlace();
        if (arm) authorPlaceReady = true;
    }
    function soon(arm) {
        window.requestAnimationFrame(function() {
            window.requestAnimationFrame(function() { finish(arm); });
        });
    }
    if (document.readyState === 'complete') {
        window.setTimeout(function() { finish(true); }, 60);
        return;
    }
    window.addEventListener('load', function() {
        window.setTimeout(function() { finish(true); }, 60);
    });
    soon(false);
}

function renderModules() {
    const container = $('#modules-container');
    container.empty();
    
    if (!lessonsData.modules || !Array.isArray(lessonsData.modules)) {
        lessonsData.modules = [];
    }
    
    lessonsData.modules.forEach((module, moduleIndex) => {
        const moduleHtml = createModuleHtml(module, moduleIndex);
        container.append(moduleHtml);
        
        // Store item data on each item element for reliable retrieval
        const moduleContainer = $(`.module-container[data-module-index="${moduleIndex}"]`);
        const itemsList = moduleContainer.find('.items-list');
        itemsList.find('.item').each(function(itemIndex) {
            const item = module.items[itemIndex];
            if (item) {
                $(this).data('item-object', item);
            }
        });
        
        // Apply header section collapsed states
        applyHeaderSectionStates(moduleIndex);
    });
    
    setupSortable();
}

/**
 * Hides the rows under a heading whose toggle is shut.
 */
function applyHeaderSectionStates(moduleIndex) {
    const itemsList = $(`.items-list[data-module-index="${moduleIndex}"]`);
    const items = itemsList.find('.item').toArray();
    
    // First, remove all collapsed-section classes to start fresh
    // This prevents items from getting stuck in hidden state
    items.forEach((itemElement) => {
        $(itemElement).removeClass('collapsed-section');
    });
    
    // Then apply collapsed states
    items.forEach((itemElement, index) => {
        const $item = $(itemElement);
        if (!$item.find('.header-toggle').hasClass('collapsed')) {
            return;
        }
        
        // Find all items after this header until the next header or end
        for (let i = index + 1; i < items.length; i++) {
            const $nextItem = $(items[i]);
            const nextItemData = $nextItem.data('item-object');
            
            // Stop at next header
            if (nextItemData && isHeadingItem(nextItemData)) {
                break;
            }
            
            // Mark as collapsed section
            $nextItem.addClass('collapsed-section');
        }
    });
}

function createModuleHtml(module, moduleIndex) {
    // TODO: Keyboard reorder (Move up/down) for every drag-reorder UI, not just this
    // authoring surface: Settings → Navigation, Lessons authoring, Discussions reorder.
    const moduleId = authorModuleId(module, moduleIndex);
    const moduleKey = authorModuleFoldKey(module, moduleIndex);
    const moduleShut = authorFoldIsShut(moduleKey);
    let headerOrdinal = 0;
    let sectionShut = false;
    const itemsHtml = (module.items || []).map((item, itemIndex) => {
        if (isHeadingItem(item)) {
            headerOrdinal += 1;
            sectionShut = authorFoldIsShut(authorHeaderFoldKey(module, moduleIndex, headerOrdinal));
            return createItemHtml(item, moduleIndex, itemIndex, module, headerOrdinal, false);
        }
        return createItemHtml(item, moduleIndex, itemIndex, module, 0, sectionShut);
    }).join('');
    
    return `
        <div class="module-container" data-module-index="${moduleIndex}" data-anchor="${authorAttr(moduleId)}">
            <div class="module-header">
                <span class="drag-handle" title="Drag to reorder" aria-hidden="true"></span>
                <button type="button" class="expand-toggle${moduleShut ? ' collapsed' : ''}" data-fold-key="${authorAttr(moduleKey)}" onclick="toggleModule(${moduleIndex})" title="Expand/Collapse" aria-label="Expand or collapse module">
                </button>
                <div style="flex: 1;">
                    <h3 class="module-title">
                        ${sanitizeFaIcon(module.icon) ? `<i class="fa ${escapeHtml(sanitizeFaIcon(module.icon))} module-icon" aria-hidden="true"></i>` : ''}
                        <span>${escapeHtml(module.title || 'Untitled Module')}</span>
                    </h3>
                </div>
                <div class="module-actions">
                    <button type="button" class="btn btn-icon" onclick="editModule(${moduleIndex})" title="Edit Module" aria-label="Edit module">
                        <i class="fa fa-pencil" aria-hidden="true"></i>
                    </button>
                    <button type="button" class="btn btn-icon" onclick="deleteModule(${moduleIndex})" title="Delete Module" aria-label="Delete module">
                        <i class="fa fa-trash" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
            <div class="module-body${moduleShut ? ' collapsed' : ''}">
                <button type="button" class="module-description module-description-edit${module.description ? '' : ' module-description-empty'}" onclick="editModule(${moduleIndex}, 'description')" title="Edit module description">
                    ${module.description ? escapeHtml(module.description) : 'Add a description (shown on the Lessons cards)'}
                </button>
                <div class="items-list" data-module-index="${moduleIndex}">
                    ${itemsHtml}
                </div>
                <div class="add-item-btn">
                    <button type="button" class="btn btn-icon" onclick="addItem(${moduleIndex})" title="Add Item" aria-label="Add item">
                        <i class="fa fa-plus" aria-hidden="true"></i>
                    </button>
                </div>
            </div>
        </div>
    `;
}

function getItemTypeIcon(itemOrType) {
    if (typeof itemOrType === 'object' && itemOrType !== null) {
        const custom = sanitizeFaIcon(itemOrType.icon);
        if (custom) {
            return custom;
        }
    }
    const kind = (typeof itemOrType === 'object' && itemOrType !== null)
        ? itemEditorKind(itemOrType)
        : itemOrType;
    const icons = {
        'heading': 'fa-header',
        'header': 'fa-header',
        'video': 'fa-play-circle',
        'reference': 'fa-external-link',
        'discussion': 'fa-comments',
        'lti': 'fa-puzzle-piece',
        'quiz': 'fa-check-square-o',
        'assignment': 'fa-file-text',
        'slide': 'fa-file-powerpoint-o',
        'web_link': 'fa-external-link',
        'html_page': 'fa-file-text-o',
        'page': 'fa-file-text-o',
        'file': 'fa-file-o'
    };
    return icons[kind] || 'fa-circle';
}

function createItemHtml(item, moduleIndex, itemIndex, module, headerOrdinal, sectionShut) {
    const type = itemEditorKind(item);
    const title = getItemTitle(item);
    const isHeader = isHeadingItem(item);
    const foldKey = isHeader ? authorHeaderFoldKey(module, moduleIndex, headerOrdinal) : '';
    const isCollapsed = isHeader && authorFoldIsShut(foldKey);
    const hidden = (!isHeader && sectionShut) ? ' collapsed-section' : '';
    
    return `
        <div class="item ${isHeader ? 'header-item' : ''}${hidden}" data-module-index="${moduleIndex}" data-item-index="${itemIndex}">
            <span class="drag-handle" title="Drag to reorder"></span>
            <div class="item-content">
                <div class="item-header">
                        ${isHeader ? `<button type="button" class="header-toggle ${isCollapsed ? 'collapsed' : ''}" data-fold-key="${authorAttr(foldKey)}" onclick="toggleHeaderSection(${moduleIndex}, ${itemIndex}, event)" title="Expand/Collapse section" aria-label="Expand or collapse section"></button>` : ''}
                    ${!isHeader ? `<span class="item-type ${type}" aria-label="${type}" title="${type}"><i class="fa ${getItemTypeIcon(item)}" aria-hidden="true"></i></span>` : ''}
                    <span class="item-title">${escapeHtml(title)}</span>
                    <div class="item-actions">
                        ${isHeader ? `<button type="button" class="btn btn-icon add-item-after-btn" onclick="addItemAfter(${moduleIndex}, ${itemIndex})" title="Add item after this header" aria-label="Add item after this header">
                            <i class="fa fa-plus" aria-hidden="true"></i>
                        </button>` : ''}
                        ${publishButtonHtml(item)}
                        <button type="button" class="btn btn-icon edit-item-btn" title="Edit Item" aria-label="Edit item">
                            <i class="fa fa-pencil" aria-hidden="true"></i>
                        </button>
                        <button type="button" class="btn btn-icon delete-item-btn" title="Delete Item" aria-label="Delete item">
                            <i class="fa fa-trash" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    `;
}

function getItemTitle(item) {
    if (itemEditorKind(item) === 'quiz') {
        const qid = parseInt(item.quiz_id, 10) || 0;
        const q = quiz1ById(qid);
        let title = item.title || (q ? q.title : (qid ? ('Quiz ' + qid) : 'Untitled Item'));
        if (qid && !q) {
            title += ' (missing)';
        }
        return title;
    }
    if (itemEditorKind(item) === 'page') {
        const pid = parseInt(item.page_id, 10) || 0;
        const p = pageById(pid);
        let title = item.title || (p ? p.title : (item.logical_key || 'Untitled page'));
        if (pid && coursePagesCache && !p) {
            title += ' (missing)';
        }
        return title;
    }
    if (itemEditorKind(item) === 'lti') {
        let title = item.title || 'Untitled Item';
        if (!ltiItemIsProvisioned(item)) {
            title += ' (not provisioned)';
        }
        return title;
    }
    if (item.title) return item.title;
    if (isHeadingItem(item)) return item.text || 'Heading';
    if (item.href) return item.href;
    if (item.filename) return item.filename;
    return 'Untitled Item';
}

function rebuildModuleItemsArray($itemsList) {
    // Rebuild a module's items array from DOM order
    const moduleIndex = $itemsList.data('module-index');
    if (moduleIndex === undefined || isNaN(moduleIndex)) return;
    
    const items = [];
    
    // Collect all items in their current DOM order
    $itemsList.find('.item').each(function(index) {
        const $item = $(this);
        
        // Check if this item was just moved from another module (has stored item data)
        const movedItem = $item.data('moved-item');
        if (movedItem !== undefined) {
            // Use the stored item object
            items.push(movedItem);
            // Store it as item-object for future use
            $item.data('item-object', movedItem);
            // Clear the moved-item data since we've used it
            $item.removeData('moved-item');
        } else {
            // Try to get item from stored item-object first (most reliable)
            const storedItem = $item.data('item-object');
            if (storedItem !== undefined) {
                items.push(storedItem);
            } else {
                // Fallback: look up item by its current module and index
                const itemModuleIndex = parseInt($item.attr('data-module-index'));
                const oldItemIndex = parseInt($item.attr('data-item-index'));
                
                // Get the actual item object from the correct module
                if (itemModuleIndex !== undefined && !isNaN(itemModuleIndex) && 
                    oldItemIndex !== undefined && !isNaN(oldItemIndex) &&
                    lessonsData.modules[itemModuleIndex] &&
                    lessonsData.modules[itemModuleIndex].items &&
                    lessonsData.modules[itemModuleIndex].items[oldItemIndex] !== undefined) {
                    const item = lessonsData.modules[itemModuleIndex].items[oldItemIndex];
                    items.push(item);
                    // Store it for future use
                    $item.data('item-object', item);
                }
            }
        }
        
        // Update data attributes to reflect new position
        $item.attr('data-module-index', moduleIndex);
        $item.attr('data-item-index', index);
    });
    
    // Update the module's items array
    lessonsData.modules[moduleIndex].items = items;
    markChanged();
}

function setupSortable() {
    // Destroy any existing sortable instances first (in case of re-render)
    if ($('#modules-container').hasClass('ui-sortable')) {
        $('#modules-container').sortable('destroy');
    }
    $('.items-list').each(function() {
        if ($(this).hasClass('ui-sortable')) {
            $(this).sortable('destroy');
        }
    });
    
    // Make modules sortable
    $('#modules-container').sortable({
        handle: '.module-header .drag-handle',
        placeholder: 'ui-sortable-placeholder',
        tolerance: 'pointer',
        update: function(event, ui) {
            // On any module reorder, sync data and re-render
            syncDataAndRender();
        }
    });
    
    // Make items within each module sortable
    $('.items-list').sortable({
        items: '> .item',
        handle: '.drag-handle',
        placeholder: 'ui-sortable-placeholder',
        tolerance: 'pointer',
        connectWith: '.items-list',
        receive: function(event, ui) {
            // When an item is received (dropped) into a new list, check if it's in a collapsed section
            const $droppedItem = ui.item;
            const $itemsList = $(this);
            
            // Find the header that this item is now under
            const allItems = $itemsList.find('.item').toArray();
            const droppedIndex = allItems.indexOf($droppedItem[0]);
            
            // Look backwards to find the nearest header
            for (let i = droppedIndex - 1; i >= 0; i--) {
                const $prevItem = $(allItems[i]);
                const prevItemData = $prevItem.data('item-object');
                
                if (prevItemData && isHeadingItem(prevItemData)) {
                    const foldKey = $prevItem.find('.header-toggle').attr('data-fold-key');
                    if (foldKey && authorFoldIsShut(foldKey)) {
                        authorFoldStore(foldKey, true);
                    }
                    break;
                }
            }
        },
        update: function(event, ui) {
            // On any item reorder (within module or between modules), sync data and re-render
            // This handles both same-module moves and cross-module moves
            syncDataAndRender();
        }
    });
}

function updateModuleField(moduleIndex, field, value) {
    if (!lessonsData.modules[moduleIndex]) return;
    lessonsData.modules[moduleIndex][field] = value;
    markChanged();
}

function addModule() {
    const newModule = {
        title: 'New Module',
        anchor: '',
        icon: '',
        description: '',
        items: []
    };
    lessonsData.modules.push(newModule);
    renderModules();
    markChanged();
    editModule(lessonsData.modules.length - 1);
}

function editModule(moduleIndex, focusField) {
    editingModuleIndex = moduleIndex;
    const module = lessonsData.modules[moduleIndex];
    
    const formHtml = `
        <div class="form-group">
            <label>Title:</label>
            <input type="text" id="edit-module-title" value="${escapeHtml(module.title || '')}">
        </div>
        <div class="form-group">
            <label>Anchor (required):</label>
            <input type="text" id="edit-module-anchor" value="${escapeHtml(module.anchor || '')}">
        </div>
        <div class="form-group">
            <label>Icon:</label>
            ${iconPickerHtml('edit-module-icon', module.icon || '', 'None')}
        </div>
        <div class="form-group">
            <label>Description:</label>
            <textarea id="edit-module-description" rows="6" placeholder="Shown on the Lessons card view">${escapeHtml(module.description || '')}</textarea>
        </div>
        <div class="form-actions">
            <button type="button" class="btn btn-primary" onclick="saveModule()">Save</button>
            <button type="button" class="btn" onclick="closeModal()">Cancel</button>
        </div>
    `;
    
    $('#modal-title').text('Edit Module');
    $('#modal-body').html(formHtml);
    bindIconPickers($('#modal-body'));
    $('#item-modal').show();
    if (focusField === 'description') {
        const desc = document.getElementById('edit-module-description');
        if (desc) {
            desc.focus();
        }
    }
}

function saveModule() {
    if (editingModuleIndex === null) return;

    const anchor = $('#edit-module-anchor').val().trim();
    if (!anchor) {
        alert('Anchor is required.');
        const input = document.getElementById('edit-module-anchor');
        if (input) {
            input.focus();
        }
        return;
    }

    const desc = $('#edit-module-description').val().trim();
    lessonsData.modules[editingModuleIndex].title = $('#edit-module-title').val().trim();
    lessonsData.modules[editingModuleIndex].anchor = anchor;
    applyPickedIcon(lessonsData.modules[editingModuleIndex], '#edit-module-icon');
    if (desc) {
        lessonsData.modules[editingModuleIndex].description = desc;
    } else {
        delete lessonsData.modules[editingModuleIndex].description;
    }
    
    closeModal();
    renderModules();
    markChanged();
}

function deleteModule(moduleIndex) {
    if (!confirm('Are you sure you want to delete this module?')) return;
    
    lessonsData.modules.splice(moduleIndex, 1);
    renderModules();
    markChanged();
}

function addItem(moduleIndex) {
    editingItemIndex = null;
    editingModuleIndex = moduleIndex;
    draftItem = getDefaultItem();
    showItemModal('Add Item', draftItem);
}

function addItemAfter(moduleIndex, afterItemIndex) {
    editingItemIndex = null;
    editingModuleIndex = moduleIndex;
    editingAfterItemIndex = afterItemIndex;
    draftItem = getDefaultItem();
    showItemModal('Add Item', draftItem);
}

function editItem(moduleIndex, itemIndex) {
    // If called with parameters (for backwards compatibility)
    if (moduleIndex !== undefined && itemIndex !== undefined) {
        editingModuleIndex = moduleIndex;
        editingItemIndex = itemIndex;
        const item = lessonsData.modules[moduleIndex].items[itemIndex];
        showItemModal('Edit Item', item);
    }
}

function editItemFromButton(button) {
    // Read indices from the item's data attributes
    const $item = $(button).closest('.item');
    const moduleIndex = parseInt($item.attr('data-module-index'));
    const itemIndex = parseInt($item.attr('data-item-index'));
    
    if (!isNaN(moduleIndex) && !isNaN(itemIndex)) {
        editingModuleIndex = moduleIndex;
        editingItemIndex = itemIndex;
        const item = lessonsData.modules[moduleIndex].items[itemIndex];
        // Migrate FCPX to reference if needed
        if ((item.type === 'video' || item.subtype === 'video') && item.FCPX && !item.reference) {
            item.reference = item.FCPX;
            delete item.FCPX;
            markChanged();
        }
        showItemModal('Edit Item', item);
    }
}

function getDefaultItem() {
    return {
        type: 'heading',
        title: ''
    };
}

function harvestItemFormDraft(item) {
    const titleEl = document.getElementById('edit-title');
    if (titleEl) {
        item.title = titleEl.value;
    }
    const hrefEl = document.getElementById('edit-href');
    if (hrefEl) {
        item.href = hrefEl.value;
    }
    ['youtube', 'kaltura_id', 'description', 'launch', 'resource_link_id'].forEach(function(key) {
        const map = {
            youtube: 'edit-youtube',
            kaltura_id: 'edit-kaltura',
            description: 'edit-description',
            launch: 'edit-launch',
            resource_link_id: 'edit-resource-link-id'
        };
        const el = document.getElementById(map[key]);
        if (el) {
            item[key] = el.value;
        }
    });
    const quizEl = document.getElementById('edit-quiz-id');
    if (quizEl && quizEl.value) {
        item.quiz_id = parseInt(quizEl.value, 10);
    }
    const contentEl = document.getElementById('edit-lti-content-id');
    if (contentEl) {
        const contentId = parseInt(contentEl.value, 10) || 0;
        if (contentId > 0) {
            item.content_id = contentId;
        }
        delete item.tool_deployment_id;
        delete item.registration_id;
        delete item.launch;
        delete item.target;
        delete item.send_name;
        delete item.send_email;
        delete item.send_grade;
        delete item.resource_link_id;
    }
    const toolEl = document.getElementById('edit-lti-tool');
    if (!contentEl && toolEl && toolEl.value) {
        item.tool_deployment_id = parseInt(toolEl.value, 10);
        delete item.registration_id;
    }
    const ltiOpenEl = document.querySelector('input[name="edit-lti-open"]:checked');
    if (!contentEl && ltiOpenEl) {
        item.target = ltiOpenEl.value;
    }
    const sendNameEl = document.getElementById('edit-lti-send-name');
    if (!contentEl && ltiClaimsVisible() && sendNameEl) {
        item.send_name = !!sendNameEl.checked;
    } else if (!contentEl) {
        delete item.send_name;
        delete item.send_email;
        delete item.send_grade;
    }
    const sendEmailEl = document.getElementById('edit-lti-send-email');
    if (!contentEl && ltiClaimsVisible() && sendEmailEl) {
        item.send_email = !!sendEmailEl.checked;
    }
    const sendGradeEl = document.getElementById('edit-lti-send-grade');
    if (!contentEl && ltiClaimsVisible() && sendGradeEl) {
        item.send_grade = !!sendGradeEl.checked;
    }
    const pageEl = document.getElementById('edit-page-id');
    if (pageEl && pageEl.value) {
        item.page_id = parseInt(pageEl.value, 10);
    }
    const targetEl = document.querySelector('input[name="edit-target"]:checked');
    if (targetEl) {
        item.target = targetEl.value;
    }
    const hrefSourceEl = document.querySelector('input[name="edit-href-source"]:checked');
    if (hrefSourceEl) {
        if (hrefSourceEl.value === 'course') {
            item.href_source = 'course';
        } else {
            delete item.href_source;
        }
    }
}

function currentEditorItem() {
    if (!draftItem) {
        draftItem = getDefaultItem();
    }
    return draftItem;
}

function showItemModal(title, item) {
    draftItem = item ? JSON.parse(JSON.stringify(item)) : getDefaultItem();
    editingOpenedItem = item ? JSON.parse(JSON.stringify(item)) : null;
    const type = itemFoundationalType(draftItem);
    
    let formHtml = `
        <div class="form-group">
            <label>Type:</label>
            <select id="edit-item-type" onchange="updateItemForm()">
                <option value="heading" ${type === 'heading' ? 'selected' : ''}>Heading</option>
                <option value="web_link" ${type === 'web_link' ? 'selected' : ''}>Web link</option>
                <option value="discussion" ${type === 'discussion' ? 'selected' : ''}>Discussion</option>
                <option value="quiz" ${type === 'quiz' ? 'selected' : ''}>Quiz</option>
                <option value="lti" ${type === 'lti' ? 'selected' : ''}>LTI link</option>
                <option value="file" ${type === 'file' ? 'selected' : ''}>File</option>
                <option value="html_page" ${type === 'html_page' ? 'selected' : ''}>Page</option>
            </select>
        </div>
        <div id="item-form-fields"></div>
        <div class="form-actions">
            <button type="button" class="btn btn-primary" onclick="saveItem()">Save</button>
            <button type="button" class="btn" onclick="closeModal()">Cancel</button>
        </div>
    `;
    
    $('#modal-title').text(title);
    $('#modal-body').html(formHtml);
    updateItemFormFields(draftItem);
    $('#item-modal').show();
}

function updateItemForm() {
    const type = $('#edit-item-type').val();
    const currentItem = currentEditorItem();
    harvestItemFormDraft(currentItem);

    if (type === 'web_link') {
        const subEl = document.getElementById('edit-link-subtype');
        const sub = subEl ? subEl.value : itemLinkSubtype(currentItem);
        currentItem.type = 'web_link';
        currentItem.subtype = sub || 'reference';
    } else if (type === 'file') {
        currentItem.type = 'file';
        if (currentItem.subtype !== 'slides') {
            delete currentItem.subtype;
        }
    } else if (type === 'html_page') {
        currentItem.type = 'html_page';
        delete currentItem.subtype;
    } else {
        currentItem.type = type;
        delete currentItem.subtype;
    }
    updateItemFormFields(currentItem);
}

function updateItemFormFields(item) {
    const type = itemEditorKind(item);
    let fieldsHtml = '';
    
    if (type === 'heading' || type === 'header') {
        fieldsHtml = `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || item.text || '')}">
            </div>
        `;
    } else if (type === 'video' || type === 'reference' || type === 'assignment' || type === 'slide') {
        const subtype = itemLinkSubtype(item);
        fieldsHtml = webLinkSubtypeSelectHtml(subtype);
        if (subtype === 'video') {
            fieldsHtml += `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}">
            </div>
            <div class="form-group">
                <label>URL:</label>
                <div class="catalog-picker-load">
                    <input type="text" id="edit-href" value="${escapeHtml(item.href || '')}">
                    ${catalogSearchButtonHtml()}
                </div>
            </div>
            <div class="form-group">
                <label>YouTube ID:</label>
                <input type="text" id="edit-youtube" value="${escapeHtml(item.youtube || '')}">
            </div>
            <div class="form-group">
                <label>Kaltura ID:</label>
                <input type="text" id="edit-kaltura" value="${escapeHtml(item.kaltura_id || '')}">
            </div>
            ${openTargetFieldsHtml(item)}
            `;
        } else {
            const hrefVal = item.href || '';
            const hrefSource = item.href_source === 'course' ? 'course' : 'url';
            fieldsHtml += `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}">
            </div>
            <div class="form-group">
                <label>Link:</label>
                <div class="form-group-radios">
                    <label><input type="radio" name="edit-href-source" value="url" ${hrefSource === 'url' ? 'checked' : ''}> URL</label>
                    <label><input type="radio" name="edit-href-source" value="course" ${hrefSource === 'course' ? 'checked' : ''}> Course content</label>
                </div>
            </div>
            <div class="form-group" id="edit-href-url-row">
                <div class="catalog-picker-load">
                    <input type="text" id="edit-href" value="${escapeHtml(hrefVal)}" placeholder="https://">
                    ${catalogSearchButtonHtml()}
                </div>
            </div>
            <div class="form-group" id="edit-href-course-row" style="display: none;">
                <button type="button" class="btn" id="edit-href-pick">Choose from course…</button>
                <div id="edit-href-chosen" class="file-picker-summary">${hrefVal ? escapeHtml(hrefVal) : 'Pages, lessons, discussions, or files.'}</div>
            </div>
            ${openTargetFieldsHtml(item)}
            `;
        }
    } else if (type === 'discussion') {
        fieldsHtml = `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}">
            </div>
            <div class="form-group">
                <label>Description:</label>
                <textarea id="edit-description" rows="3">${escapeHtml(item.description || '')}</textarea>
            </div>
            <div class="form-group">
                <label>Resource Link ID:</label>
                <input type="text" id="edit-resource-link-id" value="${escapeHtml(item.resource_link_id || '')}" placeholder="Leave blank to generate from the title">
            </div>
        `;
    } else if (type === 'quiz') {
        fieldsHtml = quizPickerFieldsHtml(item);
    } else if (type === 'page') {
        fieldsHtml = pagePickerFieldsHtml(item);
    } else if (type === 'lti') {
        fieldsHtml = ltiPickerFieldsHtml(item);
    } else if (type === 'file') {
        const subtypeVal = item.subtype || '';
        filePickerState = {
            sha256: item.sha256 || '',
            filename: item.filename || '',
            href: item.href || '',
            content_type: item.content_type || '',
            path: item.path || item.filename || item.title || ''
        };
        fieldsHtml = `
            <div class="form-group">
                <label>Title:</label>
                <input type="text" id="edit-title" value="${escapeHtml(item.title || '')}">
            </div>
            <div class="form-group">
                <label>File:</label>
                <select id="edit-file-picker">
                    <option value="">Loading files…</option>
                </select>
                <div id="file-picker-summary" class="file-picker-summary"></div>
            </div>
            <div class="form-group">
                <label>Subtype:</label>
                <select id="edit-subtype">
                    <option value="" ${subtypeVal === '' ? 'selected' : ''}>None</option>
                    <option value="slides" ${subtypeVal === 'slides' ? 'selected' : ''}>Slides</option>
                </select>
            </div>
        `;
    }

    if (type !== 'heading' && type !== 'header') {
        fieldsHtml += `
            <div class="form-group">
                <label>Icon:</label>
                ${iconPickerHtml('edit-item-icon', item.icon || '', 'Default for this type')}
            </div>
        `;
    }
    
    $('#item-form-fields').html(fieldsHtml);
    bindIconPickers($('#item-form-fields'));
    if (type === 'file') {
        updateFilePickerSummary();
        populateFilePicker(item);
    }
    if (type === 'page') {
        populatePagePicker(item);
    }
    if (document.getElementsByName('edit-href-source').length) {
        updateWebLinkSourceRows();
    }
}

function loadCourseFiles() {
    if (courseFilesCache) {
        return Promise.resolve(courseFilesCache);
    }
    if (!filesJsonUrl) {
        return Promise.resolve([]);
    }
    return fetch(filesJsonUrl, { credentials: 'same-origin' })
        .then(function(resp) {
            if (!resp.ok) {
                throw new Error('Could not load course files');
            }
            return resp.json();
        })
        .then(function(data) {
            courseFilesCache = Array.isArray(data) ? data : [];
            return courseFilesCache;
        });
}

function applyPickedFile(file) {
    const prevFilename = filePickerState.filename || '';
    const titleEl = document.getElementById('edit-title');
    const currentTitle = titleEl ? titleEl.value.trim() : '';
    filePickerState = {
        sha256: file.sha256 || file.id || '',
        filename: file.filename || file.title || '',
            href: file.href || file.url || '',
            content_type: file.content_type || '',
            path: file.path || file.filename || file.title || ''
    };
    if (titleEl && (!currentTitle || currentTitle === prevFilename)) {
        titleEl.value = filePickerState.filename;
    }
    updateFilePickerSummary();
}

function updateFilePickerSummary() {
    const el = document.getElementById('file-picker-summary');
    if (!el) {
        return;
    }
    if (!filePickerState.sha256) {
        el.textContent = 'Choose a file to fill filename, content type, and download link.';
        return;
    }
    const bits = [];
    if (filePickerState.path) {
        bits.push(filePickerState.path);
    } else if (filePickerState.filename) {
        bits.push(filePickerState.filename);
    }
    if (filePickerState.content_type) {
        bits.push(filePickerState.content_type);
    }
    el.textContent = bits.join(' · ');
}

function populateFilePicker(item) {
    const select = document.getElementById('edit-file-picker');
    if (!select) {
        return;
    }
    loadCourseFiles().then(function(files) {
        const selectedSha = (item && item.sha256) ? String(item.sha256).toLowerCase() : '';
        select.innerHTML = '';
        if (!files.length) {
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = 'No files in this course';
            select.appendChild(empty);
            const hint = document.getElementById('file-picker-summary');
            if (hint) {
                hint.innerHTML = filesHomeUrl
                    ? 'Upload a file in <a href="' + escapeHtml(filesHomeUrl) + '" target="_blank" rel="noopener">Files</a> first.'
                    : 'No files are available to pick.';
            }
            return;
        }
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Select a file…';
        select.appendChild(placeholder);

        const groups = {};
        files.forEach(function(file) {
            const folder = file.folder || '';
            if (!groups[folder]) {
                groups[folder] = [];
            }
            groups[folder].push(file);
        });
        Object.keys(groups).sort(function(a, b) {
            return a.localeCompare(b);
        }).forEach(function(folder) {
            const og = document.createElement('optgroup');
            og.label = folder === '' ? 'Course files' : folder;
            groups[folder].forEach(function(file) {
                const opt = document.createElement('option');
                opt.value = file.sha256 || file.id || '';
                opt.textContent = file.filename || file.title || opt.value;
                if (opt.value && opt.value.toLowerCase() === selectedSha) {
                    opt.selected = true;
                    applyPickedFile(file);
                }
                og.appendChild(opt);
            });
            select.appendChild(og);
        });

        if (selectedSha && !select.value) {
            const missing = document.createElement('option');
            missing.value = selectedSha;
            missing.textContent = (item.filename || 'Current file') + ' (not in Files)';
            missing.selected = true;
            select.insertBefore(missing, select.options[1] || null);
        }

        select.onchange = function() {
            const sha = select.value;
            const file = files.find(function(f) {
                return (f.sha256 || f.id) === sha;
            });
            if (file) {
                applyPickedFile(file);
            }
        };
        updateFilePickerSummary();
    }).catch(function() {
        select.innerHTML = '';
        const err = document.createElement('option');
        err.value = '';
        err.textContent = 'Could not load files';
        select.appendChild(err);
        const hint = document.getElementById('file-picker-summary');
        if (hint) {
            hint.textContent = 'Could not load the course Files list.';
        }
    });
}

function loadCoursePages() {
    if (coursePagesCache) {
        return Promise.resolve(coursePagesCache);
    }
    if (!pagesJsonUrl) {
        return Promise.resolve([]);
    }
    return fetch(pagesJsonUrl, { credentials: 'same-origin' })
        .then(function(resp) {
            if (!resp.ok) {
                throw new Error('Could not load course pages');
            }
            return resp.json();
        })
        .then(function(data) {
            coursePagesCache = Array.isArray(data) ? data : [];
            return coursePagesCache;
        });
}

function populatePagePicker(item) {
    const select = document.getElementById('edit-page-id');
    if (!select) {
        return;
    }
    const selected = parseInt(item && item.page_id, 10) || 0;
    loadCoursePages().then(function(pages) {
        select.innerHTML = '';
        const createHint = pagesAddUrl
            ? `<a href="${escapeHtml(pagesAddUrl)}" target="_blank" rel="noopener noreferrer">Create a page</a>, then come back and add it here.`
            : 'Create a page in Pages, then come back.';
        if (!pages.length && !selected) {
            const empty = document.createElement('option');
            empty.value = '';
            empty.textContent = 'No pages in this course';
            select.appendChild(empty);
            const hint = document.getElementById('page-picker-summary');
            if (hint) {
                hint.innerHTML = 'No pages in this course yet. ' + createHint;
            }
            return;
        }
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = 'Choose a page…';
        select.appendChild(placeholder);
        let found = false;
        pages.forEach(function(p) {
            const opt = document.createElement('option');
            opt.value = String(p.id);
            opt.textContent = p.title || p.logical_key || ('Page ' + p.id);
            if (parseInt(p.id, 10) === selected) {
                opt.selected = true;
                found = true;
            }
            select.appendChild(opt);
        });
        if (selected && !found) {
            const missing = document.createElement('option');
            missing.value = String(selected);
            missing.textContent = (item.title || item.logical_key || ('Page ' + selected)) + ' — missing from this course';
            missing.selected = true;
            select.insertBefore(missing, select.options[1] || null);
            const hint = document.getElementById('page-picker-summary');
            if (hint) {
                hint.textContent = 'This lesson still points at a page that is not in this course. Keep it, pick another page, or delete the item.';
            }
        }
        select.onchange = onPagePicked;
    }).catch(function() {
        select.innerHTML = '';
        const err = document.createElement('option');
        err.value = '';
        err.textContent = 'Could not load pages';
        select.appendChild(err);
        const hint = document.getElementById('page-picker-summary');
        if (hint) {
            hint.textContent = 'Could not load the course Pages list.';
        }
    });
}

function updateWebLinkSourceRows() {
    const source = $('input[name="edit-href-source"]:checked').val();
    if (source === 'course') {
        $('#edit-href-url-row').hide();
        $('#edit-href-course-row').show();
    } else {
        $('#edit-href-url-row').show();
        $('#edit-href-course-row').hide();
    }
}

function catalogSearchButtonHtml() {
    if (!courseCatalogs.length) {
        return '';
    }
    const label = courseCatalogs.length === 1 ? 'Search catalog' : 'Search catalogs';
    return `<button type="button" class="btn" id="edit-catalog-open" title="${label}" aria-label="${label}"><i class="fa fa-search" aria-hidden="true"></i></button>`;
}

function catalogRecord(entry) {
    if (entry && typeof entry === 'object') {
        const url = String(entry.url || '');
        const name = String(entry.name || '').trim() || url;
        return { name: name, url: url };
    }
    const url = String(entry || '');
    return { name: url, url: url };
}

function openCatalogSearch() {
    if (!courseCatalogs.length) {
        return;
    }
    $('#catalog-modal').show();
    if (courseCatalogs.length === 1) {
        loadCatalogChoice(catalogRecord(courseCatalogs[0]));
        return;
    }
    showCatalogChoices();
}

function closeCatalogModal() {
    catalogRequest++;
    $('#catalog-modal').hide();
}

function catalogModalBody() {
    return document.getElementById('catalog-modal-body');
}

function showCatalogChoices() {
    const title = document.getElementById('catalog-modal-title');
    const body = catalogModalBody();
    if (!title || !body) {
        return;
    }
    title.textContent = 'Catalogs';
    body.replaceChildren();
    const note = document.createElement('p');
    note.textContent = 'Choose a catalog.';
    body.appendChild(note);
    courseCatalogs.forEach(function(entry) {
        const record = catalogRecord(entry);
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn catalog-choice';
        button.textContent = record.name;
        button.addEventListener('click', function() {
            loadCatalogChoice(record);
        });
        body.appendChild(button);
    });
}

function loadCatalogChoice(entry) {
    const record = catalogRecord(entry);
    const title = document.getElementById('catalog-modal-title');
    const body = catalogModalBody();
    if (!title || !body || !record.url) {
        return;
    }
    const request = ++catalogRequest;
    title.textContent = record.name || 'Search catalog';
    body.replaceChildren();
    const status = document.createElement('p');
    status.textContent = 'Loading…';
    body.appendChild(status);
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: { action: 'catalog', url: record.url },
        success: function(response) {
            if (request !== catalogRequest) {
                return;
            }
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (!result || !result.success) {
                showCatalogError((result && result.error) || 'Could not load that catalog.');
                return;
            }
            catalogItems = Array.isArray(result.items) ? result.items : [];
            showCatalogItems(result);
        },
        error: function(xhr) {
            if (request !== catalogRequest) {
                return;
            }
            let message = 'Could not load that catalog.';
            try {
                const body = xhr.responseJSON || JSON.parse(xhr.responseText || '');
                if (body && body.error) {
                    message = body.error;
                }
            } catch (e) {
            }
            showCatalogError(message);
        }
    });
}

function showCatalogError(message) {
    const body = catalogModalBody();
    if (!body) {
        return;
    }
    body.replaceChildren();
    if (courseCatalogs.length > 1) {
        body.appendChild(catalogBackButton());
    }
    const status = document.createElement('p');
    status.textContent = message;
    body.appendChild(status);
}

function catalogBackButton() {
    const back = document.createElement('button');
    back.type = 'button';
    back.className = 'btn';
    back.textContent = 'Catalogs';
    back.addEventListener('click', showCatalogChoices);
    return back;
}

function showCatalogItems(result) {
    const title = document.getElementById('catalog-modal-title');
    const body = catalogModalBody();
    if (!title || !body) {
        return;
    }
    title.textContent = result.title || 'Search catalog';
    body.replaceChildren();
    if (courseCatalogs.length > 1) {
        body.appendChild(catalogBackButton());
    }
    if (result.description) {
        const about = document.createElement('p');
        about.textContent = result.description;
        body.appendChild(about);
    }
    const search = document.createElement('input');
    search.type = 'search';
    search.id = 'catalog-search';
    search.placeholder = 'Search videos';
    search.autocomplete = 'off';
    search.addEventListener('input', function() {
        renderCatalogSearch(search.value);
    });
    body.appendChild(search);
    const list = document.createElement('div');
    list.id = 'catalog-search-items';
    list.className = 'catalog-picker-items';
    body.appendChild(list);
    renderCatalogSearch('');
    search.focus();
}

function catalogQueryMatches(item, query) {
    const hay = ((item.title || '') + '\n' + (item.content_text || '')).toLowerCase();
    const terms = String(query || '').toLowerCase().split(/\s+/).filter(Boolean);
    if (!terms.length) {
        return true;
    }
    return terms.every(function(term) {
        return hay.indexOf(term) !== -1;
    });
}

function renderCatalogSearch(query) {
    const list = document.getElementById('catalog-search-items');
    if (!list) {
        return;
    }
    list.replaceChildren();
    const matches = catalogItems.filter(function(item) {
        return catalogQueryMatches(item, query);
    });
    if (!matches.length) {
        const empty = document.createElement('p');
        empty.className = 'file-picker-empty';
        empty.textContent = String(query || '').trim() ? 'No matching videos.' : 'This catalog has no videos.';
        list.appendChild(empty);
        return;
    }
    const current = (document.getElementById('edit-href') || {}).value || '';
    matches.forEach(function(item) {
        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'catalog-picker-item';
        const itemUrl = item.url || '';
        const itemTitle = item.title || '';
        if (itemUrl && itemUrl === current.trim()) {
            button.classList.add('is-selected');
        }
        const heading = document.createElement('strong');
        heading.textContent = itemTitle || itemUrl || 'Untitled';
        button.appendChild(heading);
        if (item.content_text) {
            const desc = document.createElement('span');
            desc.textContent = item.content_text;
            button.appendChild(desc);
        }
        button.addEventListener('click', function() {
            applyCatalogPick(itemUrl, itemTitle);
            closeCatalogModal();
        });
        list.appendChild(button);
    });
}

function applyCatalogPick(url, title) {
    if (!url) {
        return;
    }
    const hrefEl = document.getElementById('edit-href');
    if (hrefEl) {
        hrefEl.value = url;
    }
    const titleEl = document.getElementById('edit-title');
    if (titleEl && !titleEl.value.trim() && title) {
        titleEl.value = title;
    }
}

function applyWebLinkPick(picked) {
    if (!picked) {
        return;
    }
    const url = picked.url || '';
    $('#edit-href').val(url);
    const titleEl = document.getElementById('edit-title');
    if (titleEl && !titleEl.value.trim() && picked.title) {
        titleEl.value = picked.title;
    }
    const chosen = document.getElementById('edit-href-chosen');
    if (chosen) {
        chosen.textContent = picked.title ? (picked.title + ' — ' + url) : url;
    }
    if (picked.targetBlank) {
        $('input[name="edit-target"][value="_blank"]').prop('checked', true);
    } else {
        $('input[name="edit-target"][value="_self"]').prop('checked', true);
    }
    $('input[name="edit-href-source"][value="course"]').prop('checked', true);
    updateWebLinkSourceRows();
}

function openTargetFieldsHtml(item) {
    const t = String(item.target || '').toLowerCase();
    const openTarget = (t === 'window' || t === 'blank' || t === '_blank') ? '_blank'
        : (t === 'embed' || t === 'inline' ? 'embed'
        : (t === 'frame' || t === '_self' || t === 'self' ? '_self' : 'modal'));
    return `
            <div class="form-group">
                <label>Open:</label>
                <div class="form-group-radios">
                    <label><input type="radio" name="edit-target" value="modal" ${openTarget === 'modal' ? 'checked' : ''}> Modal</label>
                    <label><input type="radio" name="edit-target" value="_blank" ${openTarget === '_blank' ? 'checked' : ''}> New page</label>
                    <label><input type="radio" name="edit-target" value="embed" ${openTarget === 'embed' ? 'checked' : ''}> Embedded inline</label>
                    <label><input type="radio" name="edit-target" value="_self" ${openTarget === '_self' ? 'checked' : ''}> Same page</label>
                </div>
            </div>
    `;
}

function applyOpenTarget(item) {
    const targetVal = $('input[name="edit-target"]:checked').val();
    if (targetVal === '_blank' || targetVal === 'embed' || targetVal === '_self') {
        item.target = targetVal;
    } else {
        item.target = 'modal';
    }
}

function saveWebLinkItem(item) {
    const subtype = $('#edit-link-subtype').val() || 'reference';
    item.title = $('#edit-title').val().trim();
    const hrefVal = $('#edit-href').val().trim();
    if (hrefVal) {
        item.href = hrefVal;
    } else {
        delete item.href;
    }
    const hrefSource = $('input[name="edit-href-source"]:checked').val();
    if (hrefSource === 'course') {
        item.href_source = 'course';
    } else {
        delete item.href_source;
    }
    delete item.filename;
    delete item.sha256;
    if (subtype === 'video') {
        item.type = 'web_link';
        item.subtype = 'video';
        const youtubeVal = $('#edit-youtube').val().trim();
        const kalturaVal = $('#edit-kaltura').val().trim();
        if (youtubeVal) { item.youtube = youtubeVal; } else { delete item.youtube; }
        if (kalturaVal) { item.kaltura_id = kalturaVal; } else { delete item.kaltura_id; }
        delete item.media;
        delete item.reference;
        delete item.FCPX;
        delete item.href_source;
        applyOpenTarget(item);
        return;
    }
    delete item.youtube;
    delete item.kaltura_id;
    delete item.media;
    delete item.reference;
    delete item.FCPX;
    item.type = 'web_link';
    item.subtype = subtype;
    applyOpenTarget(item);
}

function saveItem() {
    const type = $('#edit-item-type').val();
    let item = draftItem ? JSON.parse(JSON.stringify(draftItem)) : {};
    
    if (type === 'heading' || type === 'header') {
        item.type = 'heading';
        delete item.subtype;
        delete item.level;
        item.title = $('#edit-title').val().trim();
        delete item.text;
    } else if (type === 'web_link') {
        saveWebLinkItem(item);
    } else if (type === 'discussion') {
        item.type = 'discussion';
        delete item.subtype;
        delete item.launch;
        item.title = $('#edit-title').val().trim();
        const descriptionVal = $('#edit-description').val().trim();
        if (descriptionVal) {
            item.description = descriptionVal;
        } else {
            delete item.description;
        }
        let rlid = $('#edit-resource-link-id').val().trim();
        if (!rlid) {
            rlid = allocateDiscussionRlid(item.title, collectUsedResourceLinkIds(editingModuleIndex, editingItemIndex));
        }
        item.resource_link_id = rlid;
    } else if (type === 'quiz') {
        const quizId = parseInt($('#edit-quiz-id').val(), 10);
        if (!quizId) {
            alert('Pick a quiz from this course. Create one under Quizzes if the list is empty.');
            return;
        }
        const selected = quiz1ById(quizId);
        item.type = 'quiz';
        delete item.subtype;
        delete item.launch;
        delete item.href;
        delete item.url;
        delete item.resource_link_id;
        delete item.custom;
        delete item.youtube;
        delete item.kaltura_id;
        delete item.media;
        delete item.reference;
        item.quiz_id = quizId;
        const titleVal = $('#edit-title').val().trim();
        item.title = titleVal || (selected ? selected.title : '');
    } else if (type === 'lti' && document.getElementById('edit-lti-content-id')) {
        const contentId = parseInt($('#edit-lti-content-id').val(), 10) || 0;
        if (!contentId) {
            alert('Pick a deployment from this course.');
            return;
        }
        item.type = 'lti';
        if (item.subtype === 'discussion') {
            delete item.subtype;
        }
        item.content_id = contentId;
        delete item.registration_id;
        delete item.tool_deployment_id;
        delete item.launch;
        delete item.target;
        delete item.send_name;
        delete item.send_email;
        delete item.send_grade;
        delete item.resource_link_id;
        delete item.custom;
        const row = ltiContentById[String(contentId)];
        const titleVal = $('#edit-title').val().trim();
        item.title = titleVal || (row && row.title) || item.title || '';
    } else if (type === 'lti') {
        const toolId = parseInt($('#edit-lti-tool').val(), 10) || 0;
        item.type = 'lti';
        if (item.subtype === 'discussion') {
            delete item.subtype;
        }
        const sendNameEl = document.getElementById('edit-lti-send-name');
        const sendEmailEl = document.getElementById('edit-lti-send-email');
        const sendGradeEl = document.getElementById('edit-lti-send-grade');
        if (ltiClaimsVisible()) {
            if (sendNameEl) {
                item.send_name = !!sendNameEl.checked;
            }
            if (sendEmailEl) {
                item.send_email = !!sendEmailEl.checked;
            }
            if (sendGradeEl) {
                item.send_grade = !!sendGradeEl.checked;
            }
        } else {
            delete item.send_name;
            delete item.send_email;
            delete item.send_grade;
        }
        if (!toolId) {
            const launchEl = document.getElementById('edit-lti-launch');
            const launch = launchEl ? launchEl.value.trim() : String(item.launch || '').trim();
            const hadDeployment = (parseInt(item.tool_deployment_id, 10) || 0) > 0;
            if (!hadDeployment && launch) {
                delete item.registration_id;
                delete item.tool_deployment_id;
                delete item.content_id;
                delete item.send_name;
                delete item.send_email;
                delete item.send_grade;
                item.title = $('#edit-title').val().trim();
                item.launch = launch;
                applyLtiOpenTarget(item);
                item.resource_link_id = ltiResourceLinkId(item.title, item.resource_link_id);
            } else if (!hadDeployment) {
                alert('A launch URL is required until this link is deployed.');
                return;
            } else {
                alert('Pick a deployment from this course.');
                return;
            }
        } else {
            const selected = ltiToolById(toolId);
            const launchEl = document.getElementById('edit-lti-launch');
            let launch = launchEl ? launchEl.value.trim() : String(item.launch || '').trim();
            if (!launch && selected && selected.launch) {
                launch = String(selected.launch).trim();
            }
            if (launch) {
                item.launch = launch;
            }
            applyLtiOpenTarget(item);
            delete item.registration_id;
            item.tool_deployment_id = toolId;
            const titleVal = $('#edit-title').val().trim();
            item.title = titleVal || (selected ? selected.title : (item.title || ''));
            item.resource_link_id = ltiResourceLinkId(item.title, item.resource_link_id);
        }
    } else if (type === 'file') {
        if (!filePickerState.sha256 || !filePickerState.href) {
            alert('Pick a file from the course Files list.');
            return;
        }
        const subtypeVal = $('#edit-subtype').length ? $('#edit-subtype').val().trim() : '';
        item.type = 'file';
        if (subtypeVal) {
            item.subtype = subtypeVal;
        } else {
            delete item.subtype;
        }
        item.title = $('#edit-title').val().trim() || filePickerState.filename;
        item.href = filePickerState.href;
        item.sha256 = filePickerState.sha256;
        item.filename = filePickerState.filename;
        if (filePickerState.path) {
            item.path = filePickerState.path;
        } else {
            delete item.path;
        }
        if (filePickerState.content_type) {
            item.content_type = filePickerState.content_type;
        } else {
            delete item.content_type;
        }
    } else if (type === 'html_page') {
        const pageId = parseInt($('#edit-page-id').val(), 10);
        if (!pageId) {
            alert('Pick a page from this course. Create one under Pages if the list is empty.');
            return;
        }
        const selected = pageById(pageId);
        const logicalKey = selected ? selected.logical_key : (item.logical_key || '');
        if (!logicalKey) {
            alert('Pick a page from this course. Create one under Pages if the list is empty.');
            return;
        }
        item.type = 'html_page';
        delete item.subtype;
        delete item.launch;
        delete item.url;
        delete item.resource_link_id;
        delete item.custom;
        delete item.youtube;
        delete item.kaltura_id;
        delete item.media;
        delete item.reference;
        delete item.filename;
        delete item.sha256;
        delete item.content_type;
        delete item.quiz_id;
        item.page_id = pageId;
        item.logical_key = logicalKey;
        item.href = pageItemHref(logicalKey);
        const titleVal = $('#edit-title').val().trim();
        item.title = titleVal || (selected ? selected.title : logicalKey);
    }

    if (item.type !== 'quiz') {
        delete item.quiz_id;
    }
    if (item.type !== 'html_page') {
        delete item.page_id;
        delete item.logical_key;
    }
    if (item.type !== 'lti') {
        delete item.registration_id;
        delete item.tool_deployment_id;
        delete item.content_id;
        delete item.send_name;
        delete item.send_email;
        delete item.send_grade;
    }
    delete item.published;

    if ($('#edit-item-icon').length) {
        applyPickedIcon(item, '#edit-item-icon');
    }
    applyDueFromForm(item);

    if (editingItemIndex !== null) {
        lessonsData.modules[editingModuleIndex].items[editingItemIndex] = item;
    } else {
        if (!lessonsData.modules[editingModuleIndex].items) {
            lessonsData.modules[editingModuleIndex].items = [];
        }
        // If editingAfterItemIndex is set, insert after that item, otherwise append to end
        if (editingAfterItemIndex !== null) {
            lessonsData.modules[editingModuleIndex].items.splice(editingAfterItemIndex + 1, 0, item);
        } else {
            lessonsData.modules[editingModuleIndex].items.push(item);
        }
    }
    
    closeModal();
    renderModules();
    let lessonDirty = true;
    if (item.type === 'lti' && item.content_id && editingItemIndex !== null && editingOpenedItem) {
        lessonDirty = stableJson(editingOpenedItem) !== stableJson(item);
    }
    if (lessonDirty) {
        markChanged();
    }
}

function stableJson(value) {
    if (value === null || typeof value !== 'object') {
        return JSON.stringify(value);
    }
    if (Array.isArray(value)) {
        return '[' + value.map(stableJson).join(',') + ']';
    }
    const keys = Object.keys(value).sort();
    return '{' + keys.map(function(key) {
        return JSON.stringify(key) + ':' + stableJson(value[key]);
    }).join(',') + '}';
}

function deleteItem(moduleIndex, itemIndex) {
    // If called with parameters (for backwards compatibility)
    if (moduleIndex !== undefined && itemIndex !== undefined) {
        if (!confirm('Are you sure you want to delete this item?')) return;
        
        lessonsData.modules[moduleIndex].items.splice(itemIndex, 1);
        renderModules();
        markChanged();
    }
}

function deleteItemFromButton(button) {
    // Read indices from the item's data attributes
    const $item = $(button).closest('.item');
    const moduleIndex = parseInt($item.attr('data-module-index'));
    const itemIndex = parseInt($item.attr('data-item-index'));
    
    if (!isNaN(moduleIndex) && !isNaN(itemIndex)) {
        if (!confirm('Are you sure you want to delete this item?')) return;
        
        lessonsData.modules[moduleIndex].items.splice(itemIndex, 1);
        renderModules();
        markChanged();
    }
}

function toggleModule(moduleIndex) {
    const moduleContainer = $(`.module-container[data-module-index="${moduleIndex}"]`);
    const moduleBody = moduleContainer.find('.module-body');
    const toggleButton = moduleContainer.find('.expand-toggle');
    
    moduleBody.toggleClass('collapsed');
    toggleButton.toggleClass('collapsed');
    authorFoldStore(toggleButton.attr('data-fold-key'), !moduleBody.hasClass('collapsed'));
    authorSavePlace();
}

function toggleHeaderSection(moduleIndex, itemIndex, event) {
    // Prevent event from interfering with drag operations
    if (event) {
        event.stopPropagation();
        event.preventDefault();
    }
    
    const itemsList = $(`.items-list[data-module-index="${moduleIndex}"]`);
    const $headerItem = itemsList.find(`.item[data-item-index="${itemIndex}"]`);
    const $toggleButton = $headerItem.find('.header-toggle');
    
    // Toggle collapsed state
    const isCollapsed = $toggleButton.hasClass('collapsed');
    const newCollapsedState = !isCollapsed;
    
    // Update toggle button
    $toggleButton.toggleClass('collapsed');
    
    // Find all items after this header until the next header or end
    const allItems = itemsList.find('.item').toArray();
    const headerIndex = allItems.indexOf($headerItem[0]);
    
    if (headerIndex === -1) return;
    
    // Show or hide items between this header and the next header
    for (let i = headerIndex + 1; i < allItems.length; i++) {
        const $nextItem = $(allItems[i]);
        const nextItemData = $nextItem.data('item-object');
        
        // Stop at next header
        if (nextItemData && isHeadingItem(nextItemData)) {
            break;
        }
        
        // Toggle visibility
        if (newCollapsedState) {
            $nextItem.addClass('collapsed-section');
        } else {
            $nextItem.removeClass('collapsed-section');
        }
    }
    
    authorFoldStore($toggleButton.attr('data-fold-key'), !newCollapsedState);
    authorSavePlace();
}

function closeModal() {
    $('#item-modal').hide();
    editingItemIndex = null;
    editingModuleIndex = null;
    editingAfterItemIndex = null;
    draftItem = null;
}

function stripHeadingLevels(data) {
    (data.modules || []).forEach(function(mod) {
        (mod.items || []).forEach(function(item) {
            if (item && (item.type === 'heading' || item.type === 'header')) {
                delete item.level;
            }
        });
    });
}

function saveChanges() {
    const modules = lessonsData.modules || [];
    for (let i = 0; i < modules.length; i++) {
        const anchor = String(modules[i].anchor || '').trim();
        if (!anchor) {
            const title = String(modules[i].title || '').trim() || ('Module ' + (i + 1));
            alert('Anchor is required. Missing on: ' + title);
            return;
        }
        modules[i].anchor = anchor;
    }
    stripHeadingLevels(lessonsData);
    const jsonData = JSON.stringify(lessonsData, null, 4);
    
    $.ajax({
        url: window.location.pathname,
        method: 'POST',
        headers: tsugiCsrfHeaders(),
        data: {
            action: 'save',
            data: jsonData
        },
        success: function(response) {
            const result = typeof response === 'string' ? JSON.parse(response) : response;
            if (result.success) {
                hasChanges = false;
                $('#save-bar').addClass('hidden');
                noteLtiLinksAfterSave();
                refreshPublishButtons();
                alert('Changes saved successfully!');
            } else {
                alert('Error saving: ' + (result.error || 'Unknown error'));
            }
        },
        error: function() {
            alert('Error saving changes. Please try again.');
        }
    });
}

function discardChanges() {
    if (!confirm('Are you sure you want to discard all unsaved changes?')) return;
    
    location.reload();
}

function escapeHtml(text) {
    if (text === null || text === undefined) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML.replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

document.addEventListener('click', function(event) {
    const modal = document.getElementById('item-modal');
    if (modal && event.target === modal) {
        closeModal();
    }
    const catalogs = document.getElementById('catalog-modal');
    if (catalogs && event.target === catalogs) {
        closeCatalogModal();
    }
});
</script>
