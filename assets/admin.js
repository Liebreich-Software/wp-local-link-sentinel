/* Liebreich Local Link & Redirect Sentinel — zero-dependency admin JS (no innerHTML, no eval) */
(function () {
	'use strict';

	document.addEventListener('DOMContentLoaded', function () {
		var printBtn = document.getElementById('llls-print-report');
		if (printBtn) {
			printBtn.addEventListener('click', function () {
				window.print();
			});
		}
	});
})();
