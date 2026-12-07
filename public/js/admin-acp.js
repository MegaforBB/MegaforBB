/*! MegaforBB ACP kabuğu: sekme çubuklarında ok/Home/End gezinmesi, aktif seçenek sekmesini görünür kılma. */
(function () {
    'use strict';
    var D = document;

    Array.prototype.forEach.call(D.querySelectorAll('[data-acp-keynav]'), function (list) {
        list.addEventListener('keydown', function (e) {
            var k = e.key;
            if (k !== 'ArrowLeft' && k !== 'ArrowRight' && k !== 'Home' && k !== 'End') { return; }
            var links = Array.prototype.slice.call(list.querySelectorAll('a[href]'));
            var i = links.indexOf(D.activeElement);
            if (i < 0) { return; }
            var rtl = getComputedStyle(list).direction === 'rtl';
            var next = k === 'Home' ? 0 : k === 'End' ? links.length - 1
                : (i + ((k === 'ArrowRight') !== rtl ? 1 : -1) + links.length) % links.length;
            e.preventDefault();
            links[next].focus();
        });
    });

    var cur = D.querySelector('.acp-otabs [aria-current="page"]');
    if (cur && cur.scrollIntoView) { cur.scrollIntoView({ block: 'nearest', inline: 'center' }); }
})();
