import postcss from 'postcss';

// The accepted Blade UI also loads unlayered legacy/inline styles. Keep v3's
// specificity/source-order cascade while using the patched v4 compiler.
export function preserveV3Cascade(css) {
    const root = postcss.parse(css);
    root.walkAtRules('layer', rule => {
        if (rule.nodes) rule.replaceWith(...rule.nodes);
        else rule.remove();
    });
    return root.toString();
}

export default function hydroboxCascade() {
    return {
        name: 'hydrobox-v3-cascade',
        enforce: 'pre',
        transform(css, id) {
            if (!id.replace(/\\/g, '/').split('?')[0].endsWith('/resources/css/app.css')) return;
            return { code: preserveV3Cascade(css), map: null };
        },
    };
}
