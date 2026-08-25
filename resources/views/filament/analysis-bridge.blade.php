{{--
    Feeds the live SEO panel from whatever fields the surrounding entry form
    happens to have.

    A content type defines its own fields, so there is no fixed selector to bind
    to. This reads the form by field-name convention and re-reads it on input,
    debounced — one analysis for a burst of typing rather than one per keystroke.

    It only reads. Nothing here writes to the form, so a bug in this bridge can
    cost an accurate score but never an author's draft.
--}}
<div
    x-data="{
        debounce: null,

        read() {
            const form = this.$root.closest('form') ?? document

            const value = (names) => {
                for (const name of names) {
                    const field = form.querySelector(
                        `[wire\\:model*='${name}'], [name*='${name}'], [data-field='${name}']`
                    )

                    if (field && typeof field.value === 'string' && field.value !== '') {
                        return field.value
                    }
                }

                return ''
            }

            return {
                title: value(['seo_title']) || value(['data.title', 'title', 'name', 'heading']),
                description: value(['seo_description']) || value(['data.excerpt', 'excerpt', 'summary']),
                slug: value(['data.slug', 'slug']),
                body: value(['data.body', 'body', 'content', 'text']),
                keyword: value(['seo_focus_keyword']),
            }
        },

        push() {
            window.dispatchEvent(new CustomEvent('seo-content-changed', { detail: this.read() }))
        },

        init() {
            this.$nextTick(() => this.push())

            const form = this.$root.closest('form') ?? document

            form.addEventListener('input', () => {
                clearTimeout(this.debounce)
                this.debounce = setTimeout(() => this.push(), 750)
            })
        },
    }"
    class="hidden"
></div>
