#!/usr/bin/env python3
"""Compares two captures. Run from the site root: compare.py <old-tag> <new-tag>."""
import glob
import json
import os
import sys

old_tag, new_tag = sys.argv[1], sys.argv[2]
out = "web/modules/custom/views_geojson_testbed/out"
old = json.load(open(f"{out}/{old_tag}.json"))
new = json.load(open(f"{out}/{new_tag}.json"))


def summarize(result):
    if "fatal" in result:
        return "FATAL " + result["fatal"]
    data = json.loads(result["json"])
    if "features" not in data:
        return result["json"]
    return [f.get("properties") for f in data["features"]]


for key in old:
    if key not in new:
        print("MISSING", key)
    elif old[key] == new[key]:
        print("SAME", key)
    else:
        print("DIFF", key)
        print("  old:", summarize(old[key]), old[key].get("errors", ""), old[key].get("log", ""))
        print("  new:", summarize(new[key]), new[key].get("errors", ""), new[key].get("log", ""))

old_http = {os.path.basename(p) for p in glob.glob(f"{out}/http-{old_tag}/*")}
new_http = {os.path.basename(p) for p in glob.glob(f"{out}/http-{new_tag}/*")}
if not old_http or not new_http:
    print("MISSING http captures: none found for", old_tag if not old_http else new_tag)
for name in sorted(old_http | new_http):
    if name not in new_http:
        print("MISSING http", name)
    elif name not in old_http:
        print("NEW http", name)
    else:
        same = open(f"{out}/http-{old_tag}/{name}").read() == open(f"{out}/http-{new_tag}/{name}").read()
        print("SAME" if same else "DIFF", "http", name)

for key in new:
    if key not in old:
        print("NEW", key)
        print("  ", summarize(new[key]), new[key].get("errors", ""), new[key].get("log", ""))
