"""Schedule rendered posts on the RentMyGhar Facebook page.

Usage: python3 schedule.py batch.json IMAGEDIR [--dry-run]
The page token is never stored: the environment's network proxy adds the
user token to graph.facebook.com requests, and the page token is fetched
into memory for each run. Posts already scheduled (same date) are skipped.
"""
import json, sys, subprocess, datetime, pathlib

PAGE_ID = "1597531973434169"
API = "https://graph.facebook.com/v21.0"
POST_TIME_IST = (18, 30)
# Lakhimpur Kheri district towns (Facebook location keys).
TARGETING = {"geo_locations": {"cities": [{"key": k} for k in [
    "1032789",  # Lakhimpur
    "1030933",  # Kheri
    "1025756",  # Gola Gokarannath
    "1038121",  # Palia Kalan
    "1132999",  # Mohammadi
    "1037290",  # Nighasan
    "1023629",  # Dhaurahra
]]}}
FOOTER = ("\n\n🌐 rentmyghar.com\n📱 Free Android app: rentmyghar.com/app\n\n"
          "#LakhimpurKheri #Lakhimpur #RoomForRent #FlatForRent #PG #Roommate #RentMyGhar")
FOOTER_HI = ("\n\n🌐 rentmyghar.com\n📱 मुफ़्त एंड्रॉयड ऐप: rentmyghar.com/app\n\n"
             "#लखीमपुरखीरी #लखीमपुर #किराये_का_कमरा #पीजी #रूममेट #LakhimpurKheri #RentMyGhar")
IST = datetime.timezone(datetime.timedelta(hours=5, minutes=30))

def curl(*args):
    out = subprocess.run(["curl", "-s", *args], capture_output=True, text=True, check=True).stdout
    return json.loads(out)

def main():
    batch, imgdir = sys.argv[1], pathlib.Path(sys.argv[2])
    dry = "--dry-run" in sys.argv
    token = curl(f"{API}/{PAGE_ID}?fields=access_token")["access_token"]
    existing = curl("-G", f"{API}/{PAGE_ID}/scheduled_posts", "--data-urlencode", "fields=scheduled_publish_time",
                    "--data-urlencode", "limit=100", "--data-urlencode", f"access_token={token}")
    taken = {datetime.datetime.fromtimestamp(int(p["scheduled_publish_time"]), IST).date().isoformat()
             for p in existing.get("data", []) if p.get("scheduled_publish_time")}
    now = datetime.datetime.now(IST)
    for p in json.load(open(batch)):
        y, m, d = map(int, p["date"].split("-"))
        when = datetime.datetime(y, m, d, *POST_TIME_IST, tzinfo=IST)
        if p["date"] in taken:
            print(p["date"], "already scheduled, skipped"); continue
        if when < now + datetime.timedelta(minutes=15) or when > now + datetime.timedelta(days=29):
            print(p["date"], "outside the scheduling window, skipped"); continue
        if dry:
            print(p["date"], "would schedule at", when.isoformat()); continue
        hindi = any("\u0900" <= c <= "\u097f" for c in p["caption"])
        footer = FOOTER_HI if hindi else FOOTER
        r = curl("-X", "POST", f"{API}/{PAGE_ID}/photos",
                 "-F", f"source=@{imgdir / (p['date'] + '.jpg')}",
                 "--form-string", f"message={p['caption']}{footer}",
                 "--form-string", "published=false",
                 "--form-string", f"scheduled_publish_time={int(when.timestamp())}",
                 "--form-string", f"targeting={json.dumps(TARGETING)}",
                 "--form-string", f"access_token={token}")
        print(p["date"], "->", r.get("post_id") or r)

if __name__ == "__main__":
    main()
