(function () {
	'use strict';

	var messages = window.PSWikiNetworkSearch;
	document.querySelectorAll('.ps-wiki-member-search').forEach(function (container) {
		var form = container.querySelector('form');
		var input = form.querySelector('input');
		var output = container.querySelector('.ps-wiki-member-results');
		var sequence = 0;
		var query = '';

		function request(endpoint, params) {
			var url = new URL(endpoint, window.location.href);
			Object.keys(params).forEach(function (key) {
				url.searchParams.set(key, params[key]);
			});
			return fetch(url.toString(), { credentials: 'include', cache: 'no-store' })
				.then(function (response) {
					return response.json().then(function (data) {
						if (!response.ok || !data.success) {
							throw new Error(typeof data.data === 'string' ? data.data : messages.unavailable);
						}
						return data.data;
					});
				});
		}

		function button(label, action) {
			var element = document.createElement('button');
			element.type = 'button';
			element.textContent = label;
			element.addEventListener('click', action);
			return element;
		}

		function showSite(site, panel, page, run) {
			panel.replaceChildren();
			var heading = document.createElement('h3');
			heading.textContent = site.name;
			panel.appendChild(heading);
			var status = document.createElement('p');
			status.textContent = messages.loadingSite;
			panel.appendChild(status);
			return request(site.endpoint, { action: 'ps_wiki_member_query', q: query, page: page })
				.then(function (items) {
					if (run !== sequence) {
						return;
					}
					status.textContent = items.length ? messages.found : messages.none;
					if (items.length) {
						var list = document.createElement('ul');
						items.forEach(function (item) {
							var url = new URL(item.url);
							if (url.protocol !== 'http:' && url.protocol !== 'https:') {
								throw new Error(messages.invalidLink);
							}
							var link = document.createElement('a');
							link.href = url.href;
							link.textContent = item.title;
							var row = document.createElement('li');
							row.appendChild(link);
							list.appendChild(row);
						});
						panel.appendChild(list);
					}
					if (page > 1) {
						panel.appendChild(button(messages.previousSection, function () { showSite(site, panel, page - 1, run); }));
					}
					if (page < 10000) {
						panel.appendChild(button(messages.nextSection, function () { showSite(site, panel, page + 1, run); }));
					}
				})
				.catch(function (error) {
					if (run === sequence) {
						status.textContent = messages.sourceError + ' ' + error.message;
					}
				});
		}

		function search(page) {
			var run = ++sequence;
			output.replaceChildren();
			var status = document.createElement('p');
			status.textContent = messages.loadingSites;
			output.appendChild(status);
			request(container.dataset.endpoint, { action: 'ps_wiki_member_sites', page: page })
				.then(function (data) {
					if (run !== sequence) {
						return;
					}
					status.textContent = data.sites.length ? messages.sitesFound : messages.noSites;
					var pending = [];
					data.sites.forEach(function (site) {
						var panel = document.createElement('section');
						output.appendChild(panel);
						pending.push({ site: site, panel: panel });
					});
					function worker() {
						if (run !== sequence || !pending.length) {
							return Promise.resolve();
						}
						var next = pending.shift();
						return showSite(next.site, next.panel, 1, run).then(worker);
					}
					Promise.all([worker(), worker(), worker()]);
					var navigation = document.createElement('nav');
					navigation.setAttribute('aria-label', messages.sitesNavigation);
					if (page > 1) {
						navigation.appendChild(button(messages.previousSites, function () { search(page - 1); }));
					}
					if (data.more && page < 10000) {
						navigation.appendChild(button(messages.nextSites, function () { search(page + 1); }));
					}
					output.appendChild(navigation);
				})
				.catch(function (error) {
					if (run === sequence) {
						status.textContent = error.message;
					}
				});
		}

		form.addEventListener('submit', function (event) {
			event.preventDefault();
			query = input.value.trim();
			if (query.length < 2 || query.length > 100) {
				output.textContent = messages.invalidQuery;
				return;
			}
			search(1);
		});
	});
}());
