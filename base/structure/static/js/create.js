document.delegateEventListener('click', '[data-action="structure-create-invite"]', function() {

	this.firstParent('.structure-create-others').qs('.structure-create-invite').classList.toggle('hide');

});
