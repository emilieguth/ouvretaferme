class FinancialYearDocument {

	static checkGeneration(url) {

		let intervalId = setInterval(async () =>

			new Ajax.Query()
				.method('post')
				.url(url)
				.fetch()
				.then(() => {
					if(qs('#load-financial-year-check-generation') === null) {
						clearInterval(intervalId);
					}
				}), 2000);
	}

}
