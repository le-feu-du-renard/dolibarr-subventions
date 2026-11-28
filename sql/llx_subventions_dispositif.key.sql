ALTER TABLE llx_subventions_dispositif ADD INDEX idx_subventions_dispositif_status (status);
ALTER TABLE llx_subventions_dispositif ADD INDEX idx_subventions_dispositif_date_limite (date_limite);
ALTER TABLE llx_subventions_dispositif ADD UNIQUE INDEX uk_subventions_dispositif_source (source, source_id, entity);
