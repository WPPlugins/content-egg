(function () {
    'use strict';

    var cfg = window.ceggPriceAlertEmail;
    if (!cfg)
        return;

    function byName(name)
    {
        return name ? document.getElementsByName(name)[0] || null : null;
    }

    function init(box)
    {
        var key = box.getAttribute('data-key');
        var fieldId = box.getAttribute('data-field');
        var subjectField = byName(box.getAttribute('data-subject'));
        var designField = byName(box.getAttribute('data-design'));
        var tagsBox = box.querySelector('.cegg-email-tags');
        var status = box.querySelector('.cegg-email-status');
        var result = box.querySelector('.cegg-email-result');
        var frame = box.querySelector('.cegg-email-frame');
        var subjectLine = box.querySelector('.cegg-email-subject');

        function design()
        {
            return designField ? designField.value : '';
        }

        // Back in stock has no classic version, so it is modern whatever the dropdown says.
        function isModern()
        {
            return key === 'back_in_stock' || design() === 'modern';
        }

        function visualEditor()
        {
            var ed = window.tinymce && window.tinymce.get(fieldId);
            return ed && !ed.isHidden() ? ed : null;
        }

        function textarea()
        {
            return document.getElementById(fieldId);
        }

        function getBody()
        {
            if (visualEditor() && window.wp && window.wp.editor && window.wp.editor.getContent)
                return window.wp.editor.getContent(fieldId);

            var ta = textarea();
            return ta ? ta.value : '';
        }

        function setBody(html)
        {
            var ed = visualEditor();
            if (ed)
            {
                ed.setContent(html);
                ed.save();
                return;
            }

            var ta = textarea();
            if (ta)
                ta.value = html;
        }

        function insert(html)
        {
            var ed = visualEditor();
            if (ed)
            {
                ed.execCommand('mceInsertContent', false, html);
                return;
            }

            var ta = textarea();
            if (!ta)
                return;

            var from = ta.selectionStart === undefined ? ta.value.length : ta.selectionStart;
            var to = ta.selectionEnd === undefined ? from : ta.selectionEnd;
            ta.value = ta.value.slice(0, from) + html + ta.value.slice(to);
            ta.selectionStart = ta.selectionEnd = from + html.length;
            ta.focus();
        }

        function chip(label, onClick)
        {
            var b = document.createElement('button');
            b.type = 'button';
            b.className = 'button button-small';
            b.textContent = label;
            b.addEventListener('click', onClick);
            return b;
        }

        function renderTags()
        {
            var list = (isModern() ? cfg.tags : cfg.classicTags)[key] || [];

            tagsBox.textContent = '';
            tagsBox.appendChild(document.createTextNode(cfg.i18n.insert + ' '));

            list.forEach(function (tag)
            {
                var text = '%' + tag + '%';
                tagsBox.appendChild(chip(text, function () { insert(text); }));
                tagsBox.appendChild(document.createTextNode(' '));
            });

            // The button class is styled by the modern layout only.
            var button = (cfg.buttons || {})[key];
            if (isModern() && button)
            {
                tagsBox.appendChild(chip(cfg.i18n.button, function ()
                {
                    insert('<p><a class="cegg-btn" href="' + button.url + '">' + button.label + '</a></p>');
                }));
            }
        }

        function say(text)
        {
            status.textContent = text;
        }

        function send(action)
        {
            say(cfg.i18n.working);

            return window.fetch(cfg.restUrl + key + '/' + action, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'X-WP-Nonce': cfg.nonce
                },
                body: JSON.stringify({
                    subject: subjectField ? subjectField.value : '',
                    body: getBody(),
                    design: design()
                })
            }).then(function (response)
            {
                return response.json().then(function (data)
                {
                    if (!response.ok)
                        throw new Error(data && data.message ? data.message : cfg.i18n.failed);
                    return data;
                });
            });
        }

        function fail(error)
        {
            say(error && error.message ? error.message : cfg.i18n.failed);
        }

        box.querySelector('.cegg-email-preview').addEventListener('click', function ()
        {
            send('preview').then(function (data)
            {
                subjectLine.textContent = cfg.i18n.subject + ' ' + data.subject;
                frame.srcdoc = data.html;
                result.hidden = false;
                say('');
            }).catch(fail);
        });

        box.querySelector('.cegg-email-test').addEventListener('click', function ()
        {
            send('test').then(function (data)
            {
                say(cfg.i18n.sentTo.replace('%s', data.to));
            }).catch(fail);
        });

        box.querySelector('.cegg-email-reset').addEventListener('click', function ()
        {
            if (!window.confirm(cfg.i18n.confirmReset))
                return;

            setBody(exampleBody(mode));
        });

        // An empty field shows the built-in text, which differs between the
        // designs. While a field still holds the built-in text of the design it
        // had, changing the dropdown swaps it for the new design's; text the
        // owner changed is left alone.
        var mode = isModern() ? 'modern' : 'classic';

        function exampleBody(m)
        {
            return cfg.examples && cfg.examples[key] ? cfg.examples[key][m] : '';
        }

        function exampleSubject(m)
        {
            return cfg.subjects && cfg.subjects[key] ? cfg.subjects[key][m] : '';
        }

        // What the visual editor may rewrite without the owner changing anything.
        function normalize(html)
        {
            var decoder = document.createElement('textarea');
            decoder.innerHTML = html;

            return decoder.value
                .replace(/<p>\s*(%[A-Z_]+%)\s*<\/p>/gi, '$1')
                .replace(/<br\s*\/?>/gi, '<br>')
                .replace(/<p>\s*<\/p>/gi, '')
                .replace(/\s+/g, '');
        }

        function swapDefaults()
        {
            var next = isModern() ? 'modern' : 'classic';
            if (next === mode)
                return;

            if (subjectField)
            {
                var subject = subjectField.value.trim();
                if (subject === '' || subject === exampleSubject(mode))
                    subjectField.value = exampleSubject(next);
            }

            var body = getBody();
            if (normalize(body) === '' || normalize(body) === normalize(exampleBody(mode)))
                setBody(exampleBody(next));

            mode = next;
        }

        if (designField)
        {
            designField.addEventListener('change', renderTags);
            designField.addEventListener('change', swapDefaults);
        }

        renderTags();
    }

    function ready()
    {
        var boxes = document.querySelectorAll('.cegg-email-body');
        for (var i = 0; i < boxes.length; i++)
            init(boxes[i]);
    }

    if (document.readyState === 'loading')
        document.addEventListener('DOMContentLoaded', ready);
    else
        ready();
})();
