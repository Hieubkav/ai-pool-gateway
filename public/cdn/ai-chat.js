(function () {
    var current = document.currentScript;
    var baseSrc = (current && current.src) ? current.src : '';
    var targetSrc;
    try {
        targetSrc = new URL('widget.iife.js', baseSrc || window.location.href).href;
    } catch (e) {
        targetSrc = '/cdn/widget.iife.js';
    }

    var next = document.createElement('script');
    next.async = current ? current.async : true;
    if (current && current.attributes) {
        for (var i = 0; i < current.attributes.length; i++) {
            var attr = current.attributes[i];
            if (attr.name !== 'src' && attr.name !== 'id') {
                next.setAttribute(attr.name, attr.value);
            }
        }
    }
    next.src = targetSrc;
    document.head.appendChild(next);
})();
