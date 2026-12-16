class Invoicing {


	static uploadFile() {

		qs('[name="attachment"]').click();

	}

	static updateFileName(input) {

		qs('#label-file-name').textContent = input.files[0] ? input.files[0].name : '';

	}
}
