class FinancialYearAccountingFile {

	static choose() {

		qs('#accounting-file-input').click();

	}

	static upload(input) {

		if(input.files.length === 0) {
			return;
		}

		startWaiter(qs('#label-accounting-file'));

		qs('#' + input.getAttribute('form')).submit();

	}

}
