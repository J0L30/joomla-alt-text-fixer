CREATE TABLE IF NOT EXISTS "#__lycoraxalt_items" (
  "id" serial NOT NULL,
  "source" varchar(20) DEFAULT '' NOT NULL,
  "item_id" bigint DEFAULT 0 NOT NULL,
  "field" varchar(20) DEFAULT '' NOT NULL,
  "img_index" bigint DEFAULT 0 NOT NULL,
  "src" varchar(2048) DEFAULT '' NOT NULL,
  "item_title" varchar(400) DEFAULT '' NOT NULL,
  "has_alt" smallint DEFAULT 0 NOT NULL,
  "current_alt" text,
  "alt_key" varchar(191) DEFAULT '' NOT NULL,
  "issues" varchar(255) DEFAULT '' NOT NULL,
  "camera" smallint DEFAULT 0 NOT NULL,
  "suggestion" varchar(400) DEFAULT '' NOT NULL,
  "confidence" varchar(10) DEFAULT 'manual' NOT NULL,
  "lang" varchar(5) DEFAULT 'en' NOT NULL,
  "fixable" smallint DEFAULT 0 NOT NULL,
  "status" varchar(10) DEFAULT '' NOT NULL,
  "scanned" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id")
);
CREATE INDEX IF NOT EXISTS "#__lycoraxalt_items_idx_item" ON "#__lycoraxalt_items" ("source", "item_id");
CREATE INDEX IF NOT EXISTS "#__lycoraxalt_items_idx_fix" ON "#__lycoraxalt_items" ("fixable", "status");
CREATE INDEX IF NOT EXISTS "#__lycoraxalt_items_idx_alt_key" ON "#__lycoraxalt_items" ("alt_key");

CREATE TABLE IF NOT EXISTS "#__lycoraxalt_originals" (
  "id" serial NOT NULL,
  "source" varchar(20) DEFAULT '' NOT NULL,
  "item_id" bigint DEFAULT 0 NOT NULL,
  "field" varchar(20) DEFAULT '' NOT NULL,
  "img_index" bigint DEFAULT 0 NOT NULL,
  "src" varchar(2048) DEFAULT '' NOT NULL,
  "alt_existed" smallint DEFAULT 0 NOT NULL,
  "original_alt" text,
  "original_tag" text,
  "written_tag" text,
  "undo_failed" smallint DEFAULT 0 NOT NULL,
  "created" timestamp without time zone NOT NULL,
  PRIMARY KEY ("id"),
  CONSTRAINT "#__lycoraxalt_originals_idx_image" UNIQUE ("source", "item_id", "field", "img_index")
);
CREATE INDEX IF NOT EXISTS "#__lycoraxalt_originals_idx_undo" ON "#__lycoraxalt_originals" ("undo_failed");
