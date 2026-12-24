// Tabs of the settings, live preview of the consent banner and the value under the pointer on the chart.
(function () {
    'use strict';
    var form = document.querySelector('[data-pz-tabs]');
    if (form) {
        var tabs = form.querySelectorAll('[data-tab]');
        tabs.forEach(function (tab) {
            tab.addEventListener('click', function () {
                tabs.forEach(function (other) { other.setAttribute('aria-selected', String(other === tab)); });
                form.querySelectorAll('[data-panel]').forEach(function (panel) { panel.hidden = panel.getAttribute('data-panel') !== tab.getAttribute('data-tab'); });
                // Saving comes back to the same tab.
                var referer = form.querySelector('input[name="_wp_http_referer"]');
                if (referer) { referer.value = referer.value.replace(/&tab=[a-z]+/, '') + '&tab=' + tab.getAttribute('data-tab'); }
            });
        });
        var banner = form.querySelector('.pz-banner');
        var preview = function () {
            var value = function (key) { var field = form.querySelector('[data-preview="' + key + '"]'); return field ? field.value.trim() : ''; };
            banner.querySelectorAll('[data-show]').forEach(function (node) { node.textContent = value(node.getAttribute('data-show')) || node.getAttribute('data-default'); });
            var position = form.querySelector('input[name$="[consent_position]"]:checked');
            banner.className = 'pz-banner is-' + (position ? position.value : 'bar');
            var hex = /^#[0-9a-fA-F]{6}$/;
            banner.style.setProperty('--accent', hex.test(value('accent')) ? value('accent') : '#1d4ed8');
            banner.style.background = hex.test(value('background')) ? value('background') : '#fff';
            banner.style.setProperty('--radius', (value('radius') === '' ? 8 : Math.min(24, Math.max(0, parseInt(value('radius'), 10) || 0))) + 'px');
        };
        if (banner) {
            form.addEventListener('input', preview);
            form.addEventListener('change', preview);
            preview();
        }
    }
    document.querySelectorAll('.pz-chart').forEach(function (chart) {
        var points = JSON.parse(chart.getAttribute('data-points') || '[]');
        var tip = chart.querySelector('.pz-tip');
        var svg = chart.querySelector('svg');
        chart.addEventListener('pointermove', function (event) {
            var box = svg.getBoundingClientRect();
            var i = Math.floor((event.clientX - box.left) / box.width * points.length);
            if (!points[i]) { tip.hidden = true; return; }
            tip.hidden = false;
            tip.textContent = points[i].d + ' · ' + points[i].v;
            tip.style.left = Math.min(box.width - tip.offsetWidth, Math.max(0, (i + 0.5) / points.length * box.width - tip.offsetWidth / 2)) + 'px';
        });
        chart.addEventListener('pointerleave', function () { tip.hidden = true; });
    });
}());
