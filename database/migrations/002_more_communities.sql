-- SELHOMES — migration 002: communities used by the first real listings (owner-supplied).
-- AI contribution declaration (supplied estimate; not independently verified): AI 5%, Human 95%.
-- AI-assisted sections, reasons and implications: Assisted with formatting SQL insertion statements.
-- Human contribution (as reported): Provided actual community names and relevant geographical information based on business operations.
INSERT IGNORE INTO communities (name, region) VALUES
    ('Adenta', 'Greater Accra'),
    ('Borteyman', 'Greater Accra'),
    ('Oyarifa', 'Greater Accra'),
    ('Accra', 'Greater Accra');
