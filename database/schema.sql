CREATE TABLE IF NOT EXISTS users (
  id BIGSERIAL PRIMARY KEY,
  email TEXT NOT NULL UNIQUE,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT 'member' CHECK (role IN ('member', 'admin')),
  account_status TEXT NOT NULL DEFAULT 'active' CHECK (account_status IN ('unclaimed', 'invited', 'active')),
  bulletin_emails_enabled BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS partners (
  id BIGSERIAL PRIMARY KEY,
  user_id BIGINT UNIQUE REFERENCES users(id) ON DELETE CASCADE,
  slug TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  linkedin_url TEXT,
  industry TEXT,
  company TEXT,
  company_url TEXT,
  email TEXT NOT NULL,
  phone TEXT,
  biography TEXT,
  profile_picture_stored_name TEXT UNIQUE,
  profile_picture_mime_type TEXT,
  profile_picture_size BIGINT,
  profile_cover_stored_name TEXT UNIQUE,
  profile_cover_mime_type TEXT,
  profile_cover_size BIGINT,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS meetings (
  id BIGSERIAL PRIMARY KEY,
  slug TEXT NOT NULL UNIQUE,
  title TEXT NOT NULL,
  meeting_date DATE NOT NULL,
  meeting_time TIME NOT NULL,
  meeting_end_time TIME,
  ends_at TIMESTAMP GENERATED ALWAYS AS (
    CASE WHEN meeting_end_time IS NULL THEN meeting_date + meeting_time + INTERVAL '150 minutes'
         WHEN meeting_end_time < meeting_time THEN (meeting_date + 1) + meeting_end_time
         ELSE meeting_date + meeting_end_time END
  ) STORED,
  address TEXT NOT NULL,
  status TEXT NOT NULL DEFAULT 'upcoming' CHECK (status IN ('upcoming', 'held', 'cancelled')),
  partners_text TEXT,
  program_text TEXT,
  location_text TEXT,
  files_text TEXT,
  guests_text TEXT,
  invite_text TEXT,
  cover_image_stored_name TEXT UNIQUE,
  cover_image_mime_type TEXT,
  cover_image_size BIGINT,
  calendar_token TEXT NOT NULL UNIQUE DEFAULT md5(random()::text || clock_timestamp()::text),
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS groups (
  id BIGSERIAL PRIMARY KEY,
  name TEXT NOT NULL UNIQUE,
  address TEXT,
  description TEXT,
  cover_image_stored_name TEXT UNIQUE,
  cover_image_mime_type TEXT,
  cover_image_size BIGINT,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS group_members (
  group_id BIGINT NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
  user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  PRIMARY KEY (group_id, user_id)
);

CREATE TABLE IF NOT EXISTS group_bulletins (
  id BIGSERIAL PRIMARY KEY,
  group_id BIGINT NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
  created_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  title TEXT NOT NULL,
  message TEXT NOT NULL,
  category TEXT NOT NULL DEFAULT 'request' CHECK (category IN ('request', 'offer', 'other')),
  status TEXT NOT NULL DEFAULT 'open' CHECK (status IN ('open', 'closed')),
  expires_at DATE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  closed_at TIMESTAMPTZ
);

CREATE TABLE IF NOT EXISTS portal_settings (
  setting_key TEXT PRIMARY KEY,
  setting_value TEXT NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  updated_by BIGINT REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO portal_settings (setting_key, setting_value)
VALUES
  ('banner_enabled', 'true'),
  ('banner_audience', 'no_group'),
  ('banner_title', 'Velkommen til Partnerportalen'),
  ('banner_message', 'Når du har oprettet din brugerprofil, kan der gå op til 24 timer, før en administrator tilføjer dig til din gruppe.')
ON CONFLICT (setting_key) DO NOTHING;

CREATE TABLE IF NOT EXISTS meeting_groups (
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  group_id BIGINT NOT NULL REFERENCES groups(id) ON DELETE CASCADE,
  PRIMARY KEY (meeting_id, group_id)
);

ALTER TABLE partners ADD COLUMN IF NOT EXISTS user_id BIGINT UNIQUE REFERENCES users(id) ON DELETE CASCADE;
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS account_status TEXT NOT NULL DEFAULT 'active'
  CHECK (account_status IN ('unclaimed', 'invited', 'active'));
ALTER TABLE partners
  ADD COLUMN IF NOT EXISTS profile_picture_stored_name TEXT UNIQUE,
  ADD COLUMN IF NOT EXISTS profile_picture_mime_type TEXT,
  ADD COLUMN IF NOT EXISTS profile_picture_size BIGINT,
  ADD COLUMN IF NOT EXISTS profile_cover_stored_name TEXT UNIQUE,
  ADD COLUMN IF NOT EXISTS profile_cover_mime_type TEXT,
  ADD COLUMN IF NOT EXISTS profile_cover_size BIGINT;
ALTER TABLE groups
  ADD COLUMN IF NOT EXISTS description TEXT,
  ADD COLUMN IF NOT EXISTS cover_image_stored_name TEXT UNIQUE,
  ADD COLUMN IF NOT EXISTS cover_image_mime_type TEXT,
  ADD COLUMN IF NOT EXISTS cover_image_size BIGINT;
ALTER TABLE meetings
  ADD COLUMN IF NOT EXISTS cover_image_stored_name TEXT UNIQUE,
  ADD COLUMN IF NOT EXISTS cover_image_mime_type TEXT,
  ADD COLUMN IF NOT EXISTS cover_image_size BIGINT;
ALTER TABLE meetings ADD COLUMN IF NOT EXISTS group_id BIGINT REFERENCES groups(id) ON DELETE SET NULL;
INSERT INTO meeting_groups (meeting_id, group_id)
SELECT id, group_id FROM meetings WHERE group_id IS NOT NULL
ON CONFLICT DO NOTHING;
CREATE INDEX IF NOT EXISTS partners_user_id_idx ON partners (user_id);
CREATE INDEX IF NOT EXISTS users_account_status_idx ON users (account_status);
CREATE INDEX IF NOT EXISTS group_members_user_id_idx ON group_members (user_id);
CREATE INDEX IF NOT EXISTS group_members_group_id_idx ON group_members (group_id);
CREATE INDEX IF NOT EXISTS group_bulletins_group_idx ON group_bulletins (group_id, created_at DESC);
CREATE INDEX IF NOT EXISTS group_bulletins_group_status_idx ON group_bulletins (group_id, status, created_at DESC);
CREATE INDEX IF NOT EXISTS meeting_groups_group_id_idx ON meeting_groups (group_id);

CREATE TABLE IF NOT EXISTS partner_labels (
  id BIGSERIAL PRIMARY KEY,
  name TEXT NOT NULL UNIQUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS partner_profile_labels (
  partner_id BIGINT NOT NULL REFERENCES partners(id) ON DELETE CASCADE,
  label_id BIGINT NOT NULL REFERENCES partner_labels(id) ON DELETE CASCADE,
  PRIMARY KEY (partner_id, label_id)
);

CREATE TABLE IF NOT EXISTS invitations (
  id BIGSERIAL PRIMARY KEY,
  email TEXT NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  admin_token TEXT,
  expires_at TIMESTAMPTZ NOT NULL,
  used_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS invitations_email_idx ON invitations (email);

CREATE TABLE IF NOT EXISTS password_reset_tokens (
  id BIGSERIAL PRIMARY KEY,
  user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  token_hash TEXT NOT NULL UNIQUE,
  created_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  expires_at TIMESTAMPTZ NOT NULL,
  used_at TIMESTAMPTZ,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE INDEX IF NOT EXISTS password_reset_tokens_user_idx
  ON password_reset_tokens (user_id, created_at DESC);

CREATE INDEX IF NOT EXISTS password_reset_tokens_expiry_idx
  ON password_reset_tokens (expires_at)
  WHERE used_at IS NULL;

ALTER TABLE meetings
  ADD COLUMN IF NOT EXISTS invitation_token TEXT UNIQUE,
  ADD COLUMN IF NOT EXISTS rsvp_approval_mode TEXT NOT NULL DEFAULT 'automatic'
    CHECK (rsvp_approval_mode IN ('automatic', 'manual'));

CREATE TABLE IF NOT EXISTS meeting_invitation_recipients (
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  invited_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  email_sent_at TIMESTAMPTZ,
  email_status TEXT NOT NULL DEFAULT 'pending' CHECK (email_status IN ('pending', 'sent', 'failed')),
  email_error TEXT,
  PRIMARY KEY (meeting_id, user_id)
);

CREATE TABLE IF NOT EXISTS meeting_rsvps (
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
  response TEXT NOT NULL CHECK (response IN ('attending', 'not_attending')),
  approval_status TEXT NOT NULL CHECK (approval_status IN ('pending', 'confirmed', 'declined')),
  responded_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  reviewed_at TIMESTAMPTZ,
  reviewed_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  attended_at TIMESTAMPTZ,
  attendance_marked_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  PRIMARY KEY (meeting_id, user_id)
);

CREATE TABLE IF NOT EXISTS meeting_attachments (
  id BIGSERIAL PRIMARY KEY,
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  original_name TEXT NOT NULL,
  stored_name TEXT NOT NULL UNIQUE,
  mime_type TEXT NOT NULL,
  file_size BIGINT NOT NULL,
  uploaded_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS partner_materials (
  id BIGSERIAL PRIMARY KEY,
  title TEXT NOT NULL,
  description TEXT,
  category TEXT NOT NULL DEFAULT 'other'
    CHECK (category IN ('logo', 'email_signature', 'web', 'flyer', 'other')),
  original_name TEXT NOT NULL,
  stored_name TEXT NOT NULL UNIQUE,
  mime_type TEXT NOT NULL,
  file_size BIGINT NOT NULL CHECK (file_size >= 0),
  uploaded_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

CREATE TABLE IF NOT EXISTS meeting_guests (
  id BIGSERIAL PRIMARY KEY,
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  added_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  registered_user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
  name TEXT NOT NULL,
  company TEXT NOT NULL,
  email TEXT NOT NULL,
  attended_at TIMESTAMPTZ,
  attendance_marked_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
  created_at TIMESTAMPTZ NOT NULL DEFAULT NOW()
);

ALTER TABLE meeting_rsvps
  ADD COLUMN IF NOT EXISTS attended_at TIMESTAMPTZ,
  ADD COLUMN IF NOT EXISTS attendance_marked_by BIGINT REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE meeting_guests
  ADD COLUMN IF NOT EXISTS registered_user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
  ADD COLUMN IF NOT EXISTS attended_at TIMESTAMPTZ,
  ADD COLUMN IF NOT EXISTS attendance_marked_by BIGINT REFERENCES users(id) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS meeting_invitation_recipients_user_idx ON meeting_invitation_recipients (user_id);
CREATE INDEX IF NOT EXISTS meeting_rsvps_user_idx ON meeting_rsvps (user_id);
CREATE INDEX IF NOT EXISTS meeting_attachments_meeting_idx ON meeting_attachments (meeting_id);
CREATE INDEX IF NOT EXISTS partner_materials_created_idx ON partner_materials (created_at DESC);
CREATE INDEX IF NOT EXISTS meeting_guests_meeting_idx ON meeting_guests (meeting_id);
CREATE INDEX IF NOT EXISTS meeting_guests_added_by_idx ON meeting_guests (added_by);
CREATE UNIQUE INDEX IF NOT EXISTS meeting_guests_registered_user_uidx
  ON meeting_guests (meeting_id, registered_user_id)
  WHERE registered_user_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS meeting_guest_invitations (
  id BIGSERIAL PRIMARY KEY,
  meeting_id BIGINT NOT NULL REFERENCES meetings(id) ON DELETE CASCADE,
  guest_id BIGINT REFERENCES meeting_guests(id) ON DELETE SET NULL,
  name TEXT NOT NULL,
  company TEXT,
  email TEXT NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  expires_at TIMESTAMPTZ NOT NULL,
  invited_at TIMESTAMPTZ NOT NULL DEFAULT NOW(),
  email_sent_at TIMESTAMPTZ,
  email_status TEXT NOT NULL DEFAULT 'pending' CHECK (email_status IN ('pending', 'sent', 'failed')),
  email_error TEXT,
  response TEXT CHECK (response IN ('attending', 'not_attending')),
  responded_at TIMESTAMPTZ,
  guest_created_by_invitation BOOLEAN NOT NULL DEFAULT FALSE
);

CREATE UNIQUE INDEX IF NOT EXISTS meeting_guest_invitations_meeting_email_uidx
  ON meeting_guest_invitations (meeting_id, LOWER(email));
CREATE INDEX IF NOT EXISTS meeting_guest_invitations_meeting_idx
  ON meeting_guest_invitations (meeting_id, invited_at DESC);

CREATE UNIQUE INDEX IF NOT EXISTS partner_labels_name_lower_uidx ON partner_labels (LOWER(TRIM(name)));
