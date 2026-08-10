import { CodeJar } from 'codejar';
import Prism from 'prismjs';
import 'prismjs/components/prism-yaml';
import 'prismjs/components/prism-docker';
import 'prismjs/components/prism-hcl'; // terraform uses HCL

// Highlight {{variable}} placeholders on top of any language
function highlightVariables(code) {
    return code.replace(
        /\{\{([a-zA-Z0-9_]+)\}\}/g,
        '<span class="cm-placeholder-var">{{$1}}</span>'
    );
}

function highlight(editor, lang) {
    const code = editor.textContent;
    let html;

    if (lang === 'terraform') {
        html = Prism.highlight(code, Prism.languages.hcl, 'hcl');
    } else if (lang === 'compose' || lang === 'k8s-deployment') {
        html = Prism.highlight(code, Prism.languages.yaml, 'yaml');
    } else if (lang === 'dockerfile') {
        html = Prism.highlight(code, Prism.languages.docker, 'docker');
    } else {
        html = code;
    }

    editor.innerHTML = highlightVariables(html);
}

window.initTemplateEditor = function (el, lang, wireModel) {
    const jar = CodeJar(el, (editor) => highlight(editor, lang), {
        tab: '  ',
        indentOn: /[({\[]$/,
    });

    jar.updateCode(el.dataset.initial || '');

    jar.onUpdate((code) => {
        wireModel.set(code);
    });

    return jar;
};
