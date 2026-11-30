(function () {
	'use strict';

	document.querySelectorAll('.ps-wiki-search').forEach(function (form) {
		var input = form.querySelector('input[type="search"]');
		var list = form.querySelector('datalist');
		var timer;
		var sequence = 0;
		input.addEventListener('input', function () {
			clearTimeout(timer);
			sequence += 1;
			var request = sequence;
			var query = input.value.trim();
			list.replaceChildren();
			if (query.length < 2) {
				return;
			}
			timer = setTimeout(function () {
				var url = new URL(form.dataset.suggestUrl);
				url.searchParams.set('action', 'ps_wiki_suggest');
				url.searchParams.set('q', query);
				fetch(url.toString(), { credentials: 'same-origin' })
					.then(function (response) {
						if (!response.ok) {
							throw new Error('Wiki suggestions unavailable');
						}
						return response.json();
					})
					.then(function (titles) {
						if (request !== sequence || !Array.isArray(titles)) {
							return;
						}
						titles.forEach(function (title) {
							var option = document.createElement('option');
							option.value = title;
							list.appendChild(option);
						});
					})
					.catch(function (error) { console.error(error); });
			}, 250);
		});
	});
}());
