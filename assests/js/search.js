
(() => {
    let nextSearchId = 0;

    function initializeProductSearch(wrapper) {
        const input = wrapper.querySelector('.product-search-input');
        const suggestions = wrapper.querySelector('.product-suggestions');
        const form = input.closest('form');
        const selectedProductId = wrapper.querySelector('[data-product-id]');
        const stockItem = wrapper.closest('.stock-out-item, .stock-in-item');
        const unitPriceInput = stockItem
            ? stockItem.querySelector('input[name="unit_price[]"]')
            : null;
        const availability = stockItem
            ? stockItem.querySelector('.product-availability')
            : null;
        let debounceTimer;
        let requestController;
        let activeIndex = -1;

        if (!input.id || document.getElementById(input.id) !== input) {
            input.id = `productSearchInput${nextSearchId}`;
        }
        if (!suggestions.id || document.getElementById(suggestions.id) !== suggestions) {
            suggestions.id = `productSuggestions${nextSearchId}`;
        }
        nextSearchId += 1;

        const label = wrapper.parentElement.querySelector('label');
        if (label) {
            label.htmlFor = input.id;
        }
        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-expanded', 'false');
        input.setAttribute('aria-controls', suggestions.id);

        function hideSuggestions() {
            suggestions.hidden = true;
            suggestions.replaceChildren();
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }

        function showMessage(message) {
            suggestions.replaceChildren();
            const item = document.createElement('li');
            item.className = 'product-suggestion-message';
            item.setAttribute('role', 'status');
            item.textContent = message;
            suggestions.appendChild(item);
            suggestions.hidden = false;
            input.setAttribute('aria-expanded', 'true');
            input.removeAttribute('aria-activedescendant');
            activeIndex = -1;
        }

        function selectSuggestion(product) {
            input.value = product.name;
            if (selectedProductId) {
                selectedProductId.value = product.id;
                unitPriceInput.value = product.selling_price ?? product.cost_price;
                const stockLabel = wrapper.dataset.stockLabel || 'Available';
                availability.textContent = `${stockLabel}: ${product.quantity} unit(s)`;
            }
            hideSuggestions();
            if (wrapper.dataset.submitOnSelect === 'true') {
                form.requestSubmit();
            }
        }

        function renderSuggestions(products) {
            suggestions.replaceChildren();
            activeIndex = -1;

            if (products.length === 0) {
                showMessage('No matching products found.');
                return;
            }

            products.forEach((product, index) => {
                const item = document.createElement('li');
                const option = document.createElement('button');
                option.type = 'button';
                option.className = 'product-suggestion';
                option.id = `${suggestions.id}Option${index}`;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');
                option.dataset.productName = product.name;
                option.dataset.productId = product.id;
                option.dataset.sellingPrice = product.selling_price ?? product.cost_price ?? '';
                option.dataset.quantity = product.quantity ?? '';
                option.tabIndex = -1;

                const name = document.createElement('span');
                name.textContent = product.name;
                option.appendChild(name);
                if (product.quantity !== undefined) {
                    const stock = document.createElement('small');
                    stock.textContent = `${wrapper.dataset.stockLabel || 'Available'}: ${product.quantity}`;
                    option.appendChild(stock);
                }
                option.addEventListener('click', () => selectSuggestion(product));
                item.appendChild(option);
                suggestions.appendChild(item);
            });

            suggestions.hidden = false;
            input.setAttribute('aria-expanded', 'true');
        }

        async function loadSuggestions(query) {
            requestController = new AbortController();
            const url = new URL(window.location.href);
            url.search = '';
            url.searchParams.set('ajax_search', query);

            try {
                const response = await fetch(url, {
                    headers: { Accept: 'application/json' },
                    signal: requestController.signal
                });
                if (!response.ok) {
                    throw new Error(`Suggestion request failed with status ${response.status}.`);
                }

                const products = await response.json();
                if (!Array.isArray(products)) {
                    throw new Error('Suggestion response was not a product list.');
                }
                renderSuggestions(products);
            } catch (error) {
                if (error.name === 'AbortError') {
                    return;
                }
                console.error(error);
                showMessage('Could not load suggestions. Please try again.');
            }
        }

        input.addEventListener('input', () => {
            clearTimeout(debounceTimer);
            if (requestController) {
                requestController.abort();
            }
            if (selectedProductId) {
                selectedProductId.value = '';
                unitPriceInput.value = '';
                availability.textContent = '';
            }

            const query = input.value.trim();
            if (query.length < 2) {
                hideSuggestions();
                return;
            }

            showMessage('Searching...');
            debounceTimer = setTimeout(() => loadSuggestions(query), 200);
        });

        input.addEventListener('keydown', (event) => {
            const options = suggestions.querySelectorAll('[role="option"]');
            if (!options.length) {
                if (event.key === 'Escape') {
                    hideSuggestions();
                }
                return;
            }

            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                const direction = event.key === 'ArrowDown' ? 1 : -1;
                activeIndex = activeIndex === -1
                    ? (direction > 0 ? 0 : options.length - 1)
                    : (activeIndex + direction + options.length) % options.length;
                options.forEach((option, index) => {
                    option.setAttribute('aria-selected', String(index === activeIndex));
                });
                input.setAttribute('aria-activedescendant', options[activeIndex].id);
            } else if (event.key === 'Enter' && activeIndex >= 0) {
                event.preventDefault();
                const option = options[activeIndex];
                selectSuggestion({
                    id: option.dataset.productId,
                    name: option.dataset.productName,
                    selling_price: option.dataset.sellingPrice,
                    quantity: option.dataset.quantity
                });
            } else if (event.key === 'Escape') {
                hideSuggestions();
            }
        });
    }

    document.querySelectorAll('.product-search-field').forEach(initializeProductSearch);
    document.addEventListener('click', (event) => {
        const activeWrapper = event.target.closest('.product-search-field');
        document.querySelectorAll('.product-search-field').forEach((wrapper) => {
            if (wrapper === activeWrapper) {
                return;
            }
            const input = wrapper.querySelector('.product-search-input');
            const suggestions = wrapper.querySelector('.product-suggestions');
            suggestions.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
        });
    });

    window.initializeProductSearch = initializeProductSearch;
})();
    