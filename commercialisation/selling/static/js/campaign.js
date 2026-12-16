document.delegateEventListener('autocompleteUpdate', '#campaign-write', function(e) {

	qs('#campaign-contacts').innerHTML = e.delegateTarget.qsa('input[name="to[]"]').length;

});

class SellingCampaign {

    static changeScheduledAt(structureId, campaignId, date) {

        new Ajax.Query()
          .url('/selling/campaign:getLimits')
          .method('post')
          .body({
              id: structureId,
              campaign: campaignId,
              date: date
          })
          .fetch();

    }

    /**
     * Le fichier part dès qu'il est choisi, et la réponse remplace le champ par le nom, le poids et
     * l'id que le formulaire postera. Au-delà de la limite de nginx, la requête s'arrête avant PHP et
     * ne revient qu'en 413, sans message : le poids se juge donc aussi ici, avec le message que le
     * serveur poserait au même endroit, et le serveur garde le dernier mot.
     */
    static uploadAttachment(input) {

        if(input.files.length === 0) {
            return;
        }

        const file = input.files[0];
        const form = input.closest('form');

        input.value = '';

        if(file.size > parseInt(input.dataset.sizeMax)) {

            const size = visibleThousands((file.size / 1024 / 1024).toLocaleString('fr-FR', {maximumFractionDigits: 1}));
            const message = input.dataset.sizeError.replace('{name}', file.name.encode()).replace('{size}', size);

            Lime.Alert.showErrors(form, [['attachment.size', message, null]]);
            return;

        }

        const body = new FormData();
        body.append('id', input.dataset.structure);
        body.append('attachment', file);

        // Le contexte verrouille le formulaire pendant l'envoi : le champ ne s'ouvre plus tant que le
        // premier fichier n'est pas parti.
        input.disabled = true;

        new Ajax.Query(form)
            .url(input.dataset.url)
            .body(body)
            .fetch()
            .finally(() => input.disabled = false);

    }

    static removeAttachment(button) {

        const wrapper = button.closest('#campaign-attachment');

        wrapper.qs('input[name="attachment"]').value = '';
        wrapper.qs('[data-attachment="add"]').classList.remove('hide');
        wrapper.qs('[data-attachment="chosen"]').remove();

    }

}