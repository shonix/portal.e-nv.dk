ALTER TABLE meetings
  ADD COLUMN IF NOT EXISTS meeting_end_time TIME,
  ADD COLUMN IF NOT EXISTS ends_at TIMESTAMP GENERATED ALWAYS AS (
    CASE WHEN meeting_end_time IS NULL THEN meeting_date + meeting_time + INTERVAL '150 minutes'
         WHEN meeting_end_time < meeting_time THEN (meeting_date + 1) + meeting_end_time
         ELSE meeting_date + meeting_end_time END
  ) STORED;
