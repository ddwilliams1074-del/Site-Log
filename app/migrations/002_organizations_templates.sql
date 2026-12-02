-- Companies ("organizations"). Every user and record belongs to one, so the app can later be
-- sold to other contractors (Stripe subscription per organization) without mixing their data.
CREATE TABLE organizations (
  id TEXT PRIMARY KEY,
  name TEXT NOT NULL DEFAULT '',
  plan TEXT NOT NULL DEFAULT 'owner',            -- 'owner' = Devin's own install, never billed
  status TEXT NOT NULL DEFAULT 'active',         -- active | trialing | past_due | canceled
  seat_limit INTEGER,                            -- NULL = unlimited
  stripe_customer_id TEXT,
  stripe_subscription_id TEXT,
  trial_ends_at TEXT,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);

INSERT INTO organizations (id, name, created_at, updated_at)
VALUES ('org-default', 'My Company', strftime('%Y-%m-%dT%H:%M:%SZ','now'), strftime('%Y-%m-%dT%H:%M:%SZ','now'));

ALTER TABLE users ADD COLUMN org_id TEXT REFERENCES organizations(id);
ALTER TABLE clients ADD COLUMN org_id TEXT REFERENCES organizations(id);
ALTER TABLE jobs ADD COLUMN org_id TEXT REFERENCES organizations(id);
ALTER TABLE tasks ADD COLUMN org_id TEXT REFERENCES organizations(id);
ALTER TABLE files ADD COLUMN org_id TEXT REFERENCES organizations(id);
ALTER TABLE attachments ADD COLUMN org_id TEXT REFERENCES organizations(id);

UPDATE users SET org_id = 'org-default';
UPDATE clients SET org_id = 'org-default';
UPDATE jobs SET org_id = 'org-default';
UPDATE tasks SET org_id = 'org-default';
UPDATE files SET org_id = 'org-default';
UPDATE attachments SET org_id = 'org-default';

CREATE INDEX users_org ON users(org_id);
CREATE INDEX jobs_org ON jobs(org_id);
CREATE INDEX tasks_org ON tasks(org_id);
CREATE INDEX attachments_org ON attachments(org_id);

-- Which job type a job was started from (template key or custom template id).
ALTER TABLE jobs ADD COLUMN job_type TEXT NOT NULL DEFAULT '';

-- Job types a company saves for itself. Built-in types live in app/templates/*.json.
CREATE TABLE job_templates (
  id TEXT PRIMARY KEY,
  org_id TEXT NOT NULL REFERENCES organizations(id) ON DELETE CASCADE,
  name TEXT NOT NULL DEFAULT '',
  description TEXT NOT NULL DEFAULT '',
  stages TEXT NOT NULL DEFAULT '[]',             -- JSON: [{name, tasks:[{title, who}]}]
  created_by TEXT REFERENCES users(id) ON DELETE SET NULL,
  created_at TEXT NOT NULL,
  updated_at TEXT NOT NULL
);
CREATE INDEX job_templates_org ON job_templates(org_id);
