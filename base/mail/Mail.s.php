<?php
namespace mail;

class MailSetting extends \Settings {

	public static $emailName;

	const EMAIL_FROM = 'ne-pas-repondre@ouvretaferme.org';

	public static $devSendOnly = [];
	// SMTP y figure pour dire le repli, sans entrer au tirage : `ProviderLib::choose()` le rend dès qu'aucun connecteur
	// de la liste n'est déclaré, qu'il y soit ou non, et seul un `$smtp` à NULL le coupe.
	public static $activeProviders = [Email::BREVO, Email::SMTP];

	/**
	 * Le serveur SMTP par lequel partent les e-mails d'une installation sans connecteur, NULL quand elle n'en a pas :
	 * ses e-mails passent alors en erreur, rien ne part par la fonction mail() de PHP (décidé le 2026-11-24).
	 * `['host' => …, 'port' => 587, 'encryption' => 'starttls', 'username' => …, 'password' => …]`, `'tls'` pour
	 * un serveur chiffré dès la connexion (port 465), `'cafile'` pour l'autorité d'un certificat privé, et sans
	 * `username` ni `password` pour un serveur qui n'en demande pas. Lu par `SmtpLib::getSettings()`.
	 */
	public static ?array $smtp = NULL;
	const MAX_WIDTH = 700;

	// La structure qui envoie l'infolettre de la plateforme et en tient les contacts, NULL sur une installation sans
	// infolettre : son formulaire ne se propose pas et son inscription est refusée.
	#[\ClosedSource]
	const ?int NEWSLETTER_STRUCTURE = NULL;

}

// Name shown as email sender
MailSetting::$emailName = \L::getVariable('siteName');
?>
