<?php
/**
 * Un document du gabarit PDF destiné à un `<iframe srcdoc>`, que le client charge par `Ajax.Query`.
 * Il part entier dans un JSON, sans les `__assets` d'`AjaxTemplate` : le client poserait sinon les
 * feuilles du PDF sur l'écran qui l'a demandé, alors qu'elles ne valent que dans le cadre.
 */
class PdfFrameTemplate extends PdfTemplate {

	public function build(Closure $callback): mixed {
		return ['html' => parent::build($callback)];
	}

}

?>
