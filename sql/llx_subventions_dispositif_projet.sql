-- Review of a funding scheme for a project (fork le-feu-du-renard, 1.3.1-fdr.4)
CREATE TABLE llx_subventions_dispositif_projet(
	rowid integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
	entity integer DEFAULT 1 NOT NULL,
	fk_dispositif integer NOT NULL,
	fk_project integer NOT NULL,
	pertinence integer DEFAULT 0 NOT NULL,
	raisons text,
	montant_possible double(24,8),
	decision varchar(16) DEFAULT 'etudier' NOT NULL,
	date_revue datetime,
	revu_par varchar(50),
	datec datetime NOT NULL,
	tms timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
	fk_user_creat integer NOT NULL,
	fk_user_modif integer
) ENGINE=innodb;
