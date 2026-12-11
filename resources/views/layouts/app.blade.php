<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('layouts.head', ['title' => $title])
    </head>
    <body>
        <div class="shell">
            @include('layouts.navigation')

            <div class="content">
                <header class="top">
                    <div>
                        <h1>{{ $title }}</h1>
                        {{-- On database management pages the question bank and its live version come first, as in the prototype. --}}
                        <small>@isset($bank['header']){{ $bank['header'] }} · @endisset{{ $subtitle }}</small>
                    </div>
                </header>

                @include('layouts.messages')

                <main id="main" class="stack">
                    {{ $slot }}
                </main>
            </div>
        </div>

        <script>
            // A form with data-confirm="…" asks before it is sent (used by every delete button).
            document.addEventListener('submit', function (event) {
                var message = event.target.dataset.confirm;
                if (message && !confirm(message)) {
                    event.preventDefault();
                }
            });

            // Long dropdowns are searchable. A <select> with MIN_OPTIONS choices or more gets
            // a text box (role=combobox) listing the choices that contain every typed word.
            // The real <select> stays in the form, hidden, so what is sent and validated is
            // unchanged and pages need no extra markup. Short lists (Yes/No, Priority, Status,
            // Role) stay native: searching two to four choices adds a step for nothing.
            // Plain script, as the project allows no library.
            (function () {
                var MIN_OPTIONS = 6;
                var count = 0;
                var current = null; // the combo whose list is open
                var combos = [];

                function matches(text, terms) {
                    text = text.toLowerCase();
                    return terms.every(function (term) { return text.indexOf(term) !== -1; });
                }

                function combo(select) {
                    var id = 'combo-' + (++count);
                    var first = select.options[0];
                    // A required select's empty first choice ("Choose a person") is a prompt, not a choice.
                    var prompt = select.required && first && first.value === '' ? first : null;
                    var wrap = document.createElement('div');
                    var input = document.createElement('input');
                    var list = document.createElement('ul');
                    var shown = [];
                    var active = -1;
                    var api;

                    wrap.className = 'combo';
                    input.type = 'text';
                    input.className = 'combo-input';
                    input.autocomplete = 'off';
                    input.setAttribute('role', 'combobox');
                    input.setAttribute('aria-autocomplete', 'list');
                    input.setAttribute('aria-expanded', 'false');
                    input.setAttribute('aria-controls', id);
                    if (select.hasAttribute('aria-label')) {
                        input.setAttribute('aria-label', select.getAttribute('aria-label'));
                    }
                    if (prompt) {
                        input.placeholder = prompt.text;
                    }
                    // A hidden required select would stop the form with an error nobody can see.
                    input.required = select.required;
                    select.required = false;
                    input.disabled = select.disabled;

                    list.id = id;
                    list.className = 'combo-list';
                    list.hidden = true;
                    list.setAttribute('role', 'listbox');

                    select.parentNode.insertBefore(wrap, select);
                    wrap.appendChild(input);
                    wrap.appendChild(select);
                    select.hidden = true;
                    // Outside any <label>, so a click on a choice can't refocus the input and reopen the list.
                    document.body.appendChild(list);

                    function sync() {
                        var option = select.options[select.selectedIndex];
                        input.value = option && option !== prompt ? option.text : '';
                    }

                    function setActive(index) {
                        if (shown[active]) {
                            shown[active].item.removeAttribute('aria-selected');
                        }
                        active = index;
                        if (shown[active]) {
                            shown[active].item.setAttribute('aria-selected', 'true');
                            shown[active].item.scrollIntoView({ block: 'nearest' });
                            input.setAttribute('aria-activedescendant', shown[active].item.id);
                        } else {
                            input.removeAttribute('aria-activedescendant');
                        }
                    }

                    function render(query) {
                        var terms = query.toLowerCase().split(/\s+/).filter(Boolean);
                        var group = null;
                        var currentIndex = 0;
                        list.innerHTML = '';
                        shown = [];
                        active = -1;
                        Array.prototype.forEach.call(select.options, function (option) {
                            if (option === prompt || !matches(option.text, terms)) {
                                return;
                            }
                            var parent = option.parentNode.tagName === 'OPTGROUP' ? option.parentNode : null;
                            if (parent && parent !== group) {
                                var head = document.createElement('li');
                                head.className = 'combo-group';
                                head.setAttribute('role', 'presentation');
                                head.textContent = parent.label;
                                list.appendChild(head);
                            }
                            group = parent;

                            var item = document.createElement('li');
                            item.id = id + '-' + option.index;
                            item.setAttribute('role', 'option');
                            item.textContent = option.text;
                            if (option.selected) {
                                item.className = 'is-current';
                                currentIndex = shown.length;
                            }
                            item.addEventListener('mousedown', function (event) {
                                event.preventDefault(); // the input keeps the focus
                                pick(option);
                            });
                            list.appendChild(item);
                            shown.push({ item: item, option: option });
                        });
                        if (!shown.length) {
                            var empty = document.createElement('li');
                            empty.className = 'combo-empty';
                            empty.setAttribute('role', 'presentation');
                            empty.textContent = 'No matches';
                            list.appendChild(empty);
                        }
                        // Just opened: start on the current choice. Typed: on the first match.
                        setActive(shown.length ? (terms.length ? 0 : currentIndex) : -1);
                    }

                    // Fixed and placed from the input, because a .tablewrap (the import mapping)
                    // would clip a list positioned inside it. Opens upwards when there is more room.
                    function place() {
                        var box = input.getBoundingClientRect();
                        var below = window.innerHeight - box.bottom;
                        list.style.left = box.left + 'px';
                        list.style.width = box.width + 'px';
                        if (below < 200 && box.top > below) {
                            list.style.top = '';
                            list.style.bottom = (window.innerHeight - box.top + 4) + 'px';
                        } else {
                            list.style.bottom = '';
                            list.style.top = (box.bottom + 4) + 'px';
                        }
                    }

                    function open(query) {
                        // :disabled, not .disabled: the read-only question form disables its fields through a <fieldset>.
                        if (input.matches(':disabled')) {
                            return;
                        }
                        if (current && current !== api) {
                            current.close();
                        }
                        render(query);
                        list.hidden = false;
                        input.setAttribute('aria-expanded', 'true');
                        current = api;
                        place();
                    }

                    // Closing always puts back the chosen option's text, so a half-typed word never stays.
                    function close() {
                        list.hidden = true;
                        input.setAttribute('aria-expanded', 'false');
                        input.removeAttribute('aria-activedescendant');
                        if (current === api) {
                            current = null;
                        }
                        sync();
                    }

                    function pick(option) {
                        if (!option.selected) {
                            option.selected = true;
                            select.dispatchEvent(new Event('change', { bubbles: true }));
                        }
                        close();
                    }

                    input.addEventListener('focus', function () { input.select(); }); // typing replaces the choice
                    input.addEventListener('click', function () {
                        if (list.hidden) {
                            open('');
                        }
                        input.select();
                    });
                    input.addEventListener('input', function () { open(input.value); });
                    input.addEventListener('keydown', function (event) {
                        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                            event.preventDefault();
                            if (list.hidden) {
                                open('');
                            } else {
                                setActive(Math.max(0, Math.min(shown.length - 1, active + (event.key === 'ArrowDown' ? 1 : -1))));
                            }
                        } else if (event.key === 'Enter' && !list.hidden) {
                            event.preventDefault(); // picks; the form is sent only when the list is closed
                            if (shown[active]) {
                                pick(shown[active].option);
                            }
                        } else if (event.key === 'Escape' && !list.hidden) {
                            event.preventDefault();
                            close();
                        } else if (event.key === 'Tab' && !list.hidden) {
                            close();
                        }
                    });
                    input.addEventListener('blur', function () {
                        if (!list.hidden) {
                            close();
                        }
                    });
                    list.addEventListener('mousedown', function (event) { event.preventDefault(); }); // keeps the focus while scrolling the list
                    select.addEventListener('change', sync);

                    api = { close: close, place: place, sync: sync, list: list };
                    sync();

                    return api;
                }

                Array.prototype.forEach.call(document.querySelectorAll('select:not([multiple])'), function (select) {
                    if (select.options.length >= MIN_OPTIONS) {
                        combos.push(combo(select));
                    }
                });

                window.addEventListener('scroll', function (event) {
                    if (current && event.target !== current.list) {
                        current.place();
                    }
                }, true);
                window.addEventListener('resize', function () {
                    if (current) {
                        current.place();
                    }
                });
                // A page restored from the back/forward cache keeps the selects' values, not the boxes' text.
                // Only then: on a normal load, pageshow comes after the boxes are ready, and could
                // wipe what someone has already started typing.
                window.addEventListener('pageshow', function (event) {
                    if (event.persisted) {
                        combos.forEach(function (box) { box.sync(); });
                    }
                });
            })();
        </script>
    </body>
</html>
