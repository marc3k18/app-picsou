-- Picsou : type de compte « placement » (REER, RPDB, fonds de travailleurs). Valeur notée à chaque relevé, jamais dans le disponible.
ALTER TABLE comptes MODIFY type ENUM('cheque','epargne','carte','pret','placement','autre') NOT NULL;
