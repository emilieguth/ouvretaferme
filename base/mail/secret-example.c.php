<?php
/**
 * Les réglages de l'envoi enregistré, à recopier dans `main/secret.c.php` d'une installation
 * qui porte ce package. Ce fichier n'est requis par personne : comme `main/secret-example.c.php`,
 * il ne donne que la forme des réglages.
 *
 * base/mail envoie par `\mail\SendLib`, qui lit ses propres réglages et non ceux de `\main\MainSetting` : en
 * dev, seules les adresses de cette liste reçoivent un e-mail.
 */
\mail\MailSetting::$devSendOnly = ['[EMAIL]'];

/*
 * Le serveur SMTP par lequel partent les e-mails, sur une installation sans connecteur d'envoi. Sans lui, chaque
 * e-mail est enregistré en erreur et ne part pas. 'encryption' vaut 'starttls' (port 587) ou 'tls' (port 465) :
 * la connexion est toujours chiffrée, et le certificat du serveur toujours vérifié. 'cafile' donne l'autorité
 * d'un certificat privé, et 'username' et 'password' s'omettent ensemble pour un serveur qui ne les demande pas.
 */
\mail\MailSetting::$smtp = [
	'host' => 'smtp.example.org',
	'port' => 587,
	'encryption' => 'starttls',
	'username' => '<n>',
	'password' => '<n>',
];
?>
