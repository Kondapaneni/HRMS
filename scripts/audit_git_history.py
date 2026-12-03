#!/usr/bin/env python3
"""Read-only inventory of reachable Git objects. Prints counts, never secret contents."""
import collections
import json
import re
import subprocess
import sys

LIMIT = 8 * 1024 * 1024
PATTERNS = {
    "google_api_key": re.compile(rb"AIza[0-9A-Za-z_-]{35}"),
    "jwt": re.compile(rb"eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}"),
    "private_key": re.compile(rb"-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----"),
    "database_uri_with_password": re.compile(rb"postgres(?:ql)?://[^:/\s]+:[^@\s]+@[^/\s]+"),
    "github_token": re.compile(rb"(?:gh[pousr]_[A-Za-z0-9]{36,}|github_pat_[A-Za-z0-9_]{50,})"),
    "aws_access_key": re.compile(rb"(?:AKIA|ASIA)[A-Z0-9]{16}"),
    "retired_maintenance_credential": re.compile(rb"AcmeDev@[0-9]{4}"),
}
KNOWN_ARTIFACTS = re.compile(r"(^|/)(chat_backup/|scratch_queries\.txt$|server\.log$|ngrok\.log$|\.env(?:$|\.(?!example$)[^/]+$))")
def git(*args):
    return subprocess.check_output(["git", *args])
def inventory(revs):
    data = git("rev-list", "--objects", *revs)
    objects = {}
    for row in data.splitlines():
        fields = row.split(b" ", 1)
        oid = fields[0]
        if len(fields) == 2:
            objects[oid] = fields[1].decode("utf-8", "replace")
        else:
            objects.setdefault(oid, "")
    return objects
def inspect(objects):
    matches = collections.Counter()
    paths = set()
    pattern_paths = collections.defaultdict(set)
    count = binary = large = 0
    with subprocess.Popen(["git","cat-file","--batch"],stdin=subprocess.PIPE,stdout=subprocess.PIPE) as proc:
        for oid, path in objects.items():
            proc.stdin.write(oid+b"\n")
            proc.stdin.flush()
            header=proc.stdout.readline().split()
            if len(header)!=3:
                raise RuntimeError("Missing Git object")
            _, kind, size = header
            size=int(size)
            if kind != b"blob" or size > LIMIT:
                remaining=size
                while remaining:
                    chunk=proc.stdout.read(min(remaining,65536))
                    if not chunk:
                        raise RuntimeError("Unexpected EOF")
                    remaining-=len(chunk)
                if kind==b"blob":
                    large+=1
                proc.stdout.read(1)
                continue
            raw=proc.stdout.read(size)
            if len(raw)!=size or proc.stdout.read(1)!=b"\n":
                raise RuntimeError("Truncated Git object")
            count+=1
            if KNOWN_ARTIFACTS.search(path):
                paths.add(path)
            if b"\x00" in raw[:8192]:
                binary+=1
                continue
            for name, pattern in PATTERNS.items():
                if pattern.search(raw):
                    matches[name]+=1
                    pattern_paths[name].add(path or '(unnamed object)')
        proc.stdin.close()
        if proc.wait()!=0:
            raise RuntimeError("Git object scan failed")
    return {"blobs_examined":count,"binary_blobs_skipped":binary,"oversize_blobs_skipped":large,
            "known_artifact_paths":sorted(paths),"pattern_hit_blob_counts":dict(sorted(matches.items())),
            "pattern_hit_paths":{name:sorted(values) for name,values in sorted(pattern_paths.items())}}
def main():
    history=inventory(["--all"])
    current={}
    for line in git("ls-tree","-r","-z","HEAD").split(b"\x00"):
        if not line: continue
        meta,path=line.split(b"\t",1)
        _,kind,oid=meta.split()
        if kind==b"blob":
            current[oid]=path.decode("utf-8","replace")
    historical=inspect(history)
    active=inspect(current)
    print(json.dumps({"reachable_commits":int(git("rev-list","--count","--all")),
        "history":historical,"current":active,
        "limitations":"Pattern-based triage; not proof of zero secrets. Binary/large objects and hidden PR refs, forks, caches and external clones may not be covered."},indent=2))
    return 1 if active["known_artifact_paths"] or active["pattern_hit_blob_counts"] else 0
if __name__=="__main__":
    sys.exit(main())
