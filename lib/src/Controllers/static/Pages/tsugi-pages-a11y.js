/**
 * Accessibility check for the Pages editor.
 *
 * Builds a same-origin preview of the unsaved page (title as h1, body in
 * .page-content, site CSS) and runs axe-core inside that document.
 * The skip-link rule is off: the real page gets its skip link from the
 * Tsugi chrome, which this preview leaves out on purpose.
 */
(function() {
    var IMPACTS = ['critical', 'serious', 'moderate', 'minor'];
    var running = false;

    function cfg() {
        return window.tsugiPagesA11y || {};
    }

    function $(id) {
        return document.getElementById(id);
    }

    function escapeHtml(value) {
        return String(value).replace(/[&<>"']/g, function(ch) {
            return {
                '&': '&amp;',
                '<': '&lt;',
                '>': '&gt;',
                '"': '&quot;',
                "'": '&#39;'
            }[ch];
        });
    }

    function pageHtml() {
        var editor = window.tsugiPageEditor;
        if (editor && typeof editor.getData === 'function') {
            return editor.getData();
        }
        var field = $('editor_body');
        return field ? field.value : '';
    }

    function pageTitle() {
        var field = $('title');
        var title = field ? String(field.value || '').trim() : '';
        return title || 'Untitled';
    }

    function renderedBody(html) {
        var settings = cfg();
        if (!settings.renderUrl) {
            return Promise.resolve(html);
        }
        var headers = { 'Content-Type': 'application/x-www-form-urlencoded' };
        if (typeof window.tsugiCsrfHeaders === 'function') {
            headers = window.tsugiCsrfHeaders(headers);
        }
        var body = new URLSearchParams();
        body.set('body', html);
        return fetch(settings.renderUrl, {
            method: 'POST',
            headers: headers,
            body: body.toString(),
            credentials: 'same-origin'
        }).then(function(response) {
            if (!response.ok) {
                throw new Error('Could not prepare the page preview.');
            }
            return response.json();
        }).then(function(data) {
            if (!data || typeof data.html !== 'string') {
                throw new Error('Could not prepare the page preview.');
            }
            return data.html;
        });
    }

    function buildDoc(title, body) {
        var settings = cfg();
        var safeTitle = escapeHtml(title);
        var pageCss = String(settings.pageCss || '').replace(/<\/style/ig, '<\\/style');
        return '<!DOCTYPE html>\n' +
            '<html lang="' + escapeHtml(settings.lang || 'en') + '">\n' +
            '<head>\n' +
            '<meta charset="utf-8">\n' +
            '<meta name="viewport" content="width=device-width, initial-scale=1.0">\n' +
            '<title>' + safeTitle + '</title>\n' +
            (settings.cssLinks || '') +
            '<style>\n' + pageCss + '\n' +
            '.tsugi-a11y-hit{outline:3px solid #c2410c !important;outline-offset:3px;}\n' +
            'body{margin:16px;}\n' +
            '</style>\n</head>\n<body>\n' +
            '<main class="container" id="main-content">\n' +
            '<h1>' + safeTitle + '</h1>\n' +
            '<div class="page-content">' + body + '</div>\n' +
            '</main>\n</body>\n</html>';
    }

    function impactClass(impact) {
        if (impact === 'critical' || impact === 'serious') {
            return 'label-danger';
        }
        if (impact === 'moderate') {
            return 'label-warning';
        }
        return 'label-default';
    }

    function impactName(impact) {
        if (!impact) {
            return 'Minor';
        }
        return impact.charAt(0).toUpperCase() + impact.slice(1);
    }

    function snippet(html) {
        var text = String(html || '').replace(/\s+/g, ' ').trim();
        if (text.length > 180) {
            return text.slice(0, 177) + '...';
        }
        return text;
    }

    function countLabel(count, singular, plural) {
        return count + ' ' + (count === 1 ? singular : plural);
    }

    function clearHits(doc) {
        var hits = doc.querySelectorAll('.tsugi-a11y-hit');
        for (var i = 0; i < hits.length; i++) {
            hits[i].classList.remove('tsugi-a11y-hit');
        }
    }

    function showNode(doc, target, button) {
        var items = document.querySelectorAll('.tsugi-a11y-item.is-active');
        for (var i = 0; i < items.length; i++) {
            items[i].classList.remove('is-active');
        }
        if (button) {
            var card = button.closest('.tsugi-a11y-item');
            if (card) {
                card.classList.add('is-active');
            }
        }
        clearHits(doc);
        var selector = Array.isArray(target) ? target[target.length - 1] : target;
        if (!selector) {
            return;
        }
        var node = null;
        try {
            node = doc.querySelector(selector);
        } catch (err) {
            node = null;
        }
        if (!node) {
            return;
        }
        node.classList.add('tsugi-a11y-hit');
        if (typeof node.scrollIntoView === 'function') {
            node.scrollIntoView({ block: 'center', behavior: 'smooth' });
        }
    }

    function addFinding(list, doc, finding) {
        var item = document.createElement('li');
        item.className = 'tsugi-a11y-item';

        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'tsugi-a11y-show';

        var badge = document.createElement('span');
        badge.className = 'label tsugi-a11y-label ' + impactClass(finding.impact);
        badge.textContent = impactName(finding.impact);
        button.appendChild(badge);
        button.appendChild(document.createTextNode(finding.help || 'Issue'));

        if (finding.detail) {
            var detail = document.createElement('span');
            detail.className = 'tsugi-a11y-help';
            detail.textContent = finding.detail;
            button.appendChild(detail);
        }
        if (finding.html) {
            var code = document.createElement('code');
            code.className = 'tsugi-a11y-snippet';
            code.textContent = snippet(finding.html);
            button.appendChild(code);
        }
        button.addEventListener('click', function() {
            showNode(doc, finding.target, button);
        });
        item.appendChild(button);

        if (finding.helpUrl) {
            var link = document.createElement('a');
            link.className = 'tsugi-a11y-rule';
            link.href = finding.helpUrl;
            link.target = '_blank';
            link.rel = 'noopener';
            link.textContent = 'Rule details';
            item.appendChild(link);
        }
        list.appendChild(item);
    }

    function flatten(results, key) {
        var rows = [];
        var groups = results[key] || [];
        groups.forEach(function(rule) {
            (rule.nodes || []).forEach(function(node) {
                rows.push({
                    impact: node.impact || rule.impact || 'minor',
                    help: rule.help || rule.id,
                    detail: node.failureSummary || '',
                    html: node.html || '',
                    target: node.target || [],
                    helpUrl: rule.helpUrl || ''
                });
            });
        });
        rows.sort(function(a, b) {
            return IMPACTS.indexOf(a.impact) - IMPACTS.indexOf(b.impact);
        });
        return rows;
    }

    function renderList(doc, title, rows) {
        if (!rows.length) {
            return null;
        }
        var wrap = document.createElement('div');
        var heading = document.createElement('h3');
        heading.className = 'h4 tsugi-a11y-group';
        heading.textContent = title;
        wrap.appendChild(heading);
        var list = document.createElement('ul');
        list.className = 'list-unstyled';
        rows.forEach(function(finding) {
            addFinding(list, doc, finding);
        });
        wrap.appendChild(list);
        return wrap;
    }

    function showResults(doc, results) {
        var summary = $('tsugi-a11y-summary');
        var box = $('tsugi-a11y-results');
        var issues = flatten(results, 'violations');
        var review = flatten(results, 'incomplete');
        box.textContent = '';

        var parts = [];
        if (issues.length) {
            parts.push(countLabel(issues.length, 'issue', 'issues'));
        } else {
            parts.push('No issues');
        }
        if (review.length) {
            parts.push(countLabel(review.length, 'item needs a look', 'items need a look'));
        }
        summary.textContent = parts.join('. ') + '.';

        var issueList = renderList(doc, 'Issues', issues);
        var reviewList = renderList(doc, 'Needs a look', review);
        if (issueList) {
            box.appendChild(issueList);
        }
        if (reviewList) {
            var note = document.createElement('p');
            note.className = 'help-block';
            note.textContent = 'The checker could not decide these. They are not failures.';
            var heading = reviewList.firstChild;
            if (heading && heading.nextSibling) {
                reviewList.insertBefore(note, heading.nextSibling);
            }
            box.appendChild(reviewList);
        }
        if (!issueList && !reviewList) {
            var ok = document.createElement('p');
            ok.textContent = 'Nothing to fix in this page.';
            box.appendChild(ok);
        }
    }

    function showError(message) {
        var summary = $('tsugi-a11y-summary');
        if (summary) {
            summary.textContent = message;
        }
    }

    function runAxe(frame) {
        var win = frame.contentWindow;
        var doc = frame.contentDocument;
        if (!win || !doc || !win.axe || typeof win.axe.run !== 'function') {
            showError('The accessibility checker did not load.');
            running = false;
            return;
        }
        win.axe.run(doc, {
            runOnly: {
                type: 'tag',
                values: ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa', 'wcag22a', 'wcag22aa']
            },
            resultTypes: ['violations', 'incomplete'],
            rules: {
                bypass: { enabled: false }
            },
            iframes: false
        }).then(function(results) {
            showResults(doc, results);
        }).catch(function(err) {
            console.error(err);
            showError('The accessibility check failed.');
        }).then(function() {
            running = false;
            var button = $('tsugi-a11y-check');
            if (button) {
                button.disabled = false;
            }
        });
    }

    function loadAxe(frame) {
        var doc = frame.contentDocument;
        var script = doc.createElement('script');
        script.src = cfg().axeUrl;
        script.onload = function() {
            runAxe(frame);
        };
        script.onerror = function() {
            showError('The accessibility checker did not load.');
            running = false;
            var button = $('tsugi-a11y-check');
            if (button) {
                button.disabled = false;
            }
        };
        doc.body.appendChild(script);
    }

    function check() {
        if (running) {
            return;
        }
        var panel = $('tsugi-a11y-panel');
        var frame = $('tsugi-a11y-frame');
        var summary = $('tsugi-a11y-summary');
        var box = $('tsugi-a11y-results');
        var button = $('tsugi-a11y-check');
        if (!panel || !frame || !summary || !box) {
            return;
        }
        running = true;
        if (button) {
            button.disabled = true;
        }
        panel.hidden = false;
        summary.textContent = 'Checking this page…';
        box.textContent = '';
        panel.scrollIntoView({ behavior: 'smooth', block: 'start' });

        var title = pageTitle();
        renderedBody(pageHtml()).then(function(body) {
            frame.onload = function() {
                frame.onload = null;
                loadAxe(frame);
            };
            // A fresh comment forces the iframe to reload on a second check.
            frame.srcdoc = buildDoc(title, body) + '\n<!-- ' + Date.now() + ' -->';
        }).catch(function(err) {
            console.error(err);
            showError('The accessibility check failed.');
            running = false;
            if (button) {
                button.disabled = false;
            }
        });
    }

    function closePanel() {
        var panel = $('tsugi-a11y-panel');
        if (panel) {
            panel.hidden = true;
        }
    }

    var checkButton = $('tsugi-a11y-check');
    if (checkButton) {
        checkButton.addEventListener('click', check);
    }
    var closeButton = $('tsugi-a11y-close');
    if (closeButton) {
        closeButton.addEventListener('click', closePanel);
    }
})();
