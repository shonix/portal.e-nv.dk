ALTER TABLE meetings
  ADD COLUMN IF NOT EXISTS calendar_token TEXT;

UPDATE meetings
SET calendar_token = md5(random()::text || clock_timestamp()::text || id::text)
WHERE calendar_token IS NULL OR BTRIM(calendar_token) = '';

ALTER TABLE meetings
  ALTER COLUMN calendar_token SET NOT NULL,
  ALTER COLUMN calendar_token SET DEFAULT md5(random()::text || clock_timestamp()::text);

CREATE UNIQUE INDEX IF NOT EXISTS meetings_calendar_token_idx
  ON meetings (calendar_token);
