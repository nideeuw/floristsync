"""Local fake of RajaOngkir (Komerce API) and OpenStreetMap Nominatim.

The app is pointed here by server.app_env(); no test ever reaches the real services.
Every request is recorded in REQUESTS so tests can check what the app asked for.
"""
import json
import threading
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from urllib.parse import parse_qs, urlsplit

HOST = "127.0.0.1"

# One fake destination. Its id is what the checkout posts as destination_id.
DESTINATION = {
    "id": 31555,
    "label": "KEBAYORAN BARU, JAKARTA SELATAN, DKI JAKARTA, 12110",
    "province_name": "DKI JAKARTA",
    "city_name": "JAKARTA SELATAN",
    "district_name": "KEBAYORAN BARU",
    "subdistrict_name": "SELONG",
    "zip_code": "12110",
}

# Shipping options for any courier. "REG" is the one tests pick.
SERVICES = [
    {"service": "REG", "description": "Layanan Reguler", "cost": 18000, "etd": "2-3 day"},
    {"service": "YES", "description": "Yakin Esok Sampai", "cost": 32000, "etd": "1 day"},
]

PLACE = {
    "lat": "-6.2441", "lon": "106.8001",
    "display_name": "Jalan Selong Raya, Kebayoran Baru, Jakarta Selatan, DKI Jakarta, 12110, Indonesia",
    "address": {"road": "Jalan Selong Raya", "house_number": "7", "postcode": "12110"},
}

REQUESTS = []
_lock = threading.Lock()


def _ok(data):
    return {"meta": {"code": 200, "status": "success"}, "data": data}


class Handler(BaseHTTPRequestHandler):
    def log_message(self, *args):
        pass

    def _send(self, status, body):
        raw = json.dumps(body).encode()
        self.send_response(status)
        self.send_header("Content-Type", "application/json")
        self.send_header("Content-Length", str(len(raw)))
        self.end_headers()
        self.wfile.write(raw)

    def _record(self, form=None):
        url = urlsplit(self.path)
        entry = {"method": self.command, "path": url.path, "query": parse_qs(url.query), "form": form or {}}
        with _lock:
            REQUESTS.append(entry)
        return entry

    def do_GET(self):
        entry = self._record()
        path, query = entry["path"], entry["query"]
        if path.endswith("/destination/domestic-destination"):
            term = (query.get("search") or [""])[0].lower()
            found = [DESTINATION] if term and term in DESTINATION["label"].lower() else []
            return self._send(200, _ok(found) if found else {"meta": {"code": 404}, "data": []})
        if path.endswith("/search"):
            term = (query.get("q") or [""])[0].lower()
            return self._send(200, [PLACE] if term and term in PLACE["display_name"].lower() else [])
        if path.endswith("/reverse"):
            return self._send(200, PLACE)
        return self._send(404, {"meta": {"code": 404}, "data": []})

    def do_POST(self):
        length = int(self.headers.get("Content-Length") or 0)
        form = {k: v[0] for k, v in parse_qs(self.rfile.read(length).decode()).items()}
        entry = self._record(form)
        if entry["path"].endswith("/calculate/domestic-cost"):
            courier = form.get("courier", "jne")
            rows = [dict(s, code=courier, name=courier.upper()) for s in SERVICES]
            return self._send(200, _ok(rows))
        # Waybill tracking and anything else: "not available", which the app handles.
        return self._send(200, {"meta": {"code": 404}, "data": []})


def start(port):
    httpd = ThreadingHTTPServer((HOST, port), Handler)
    thread = threading.Thread(target=httpd.serve_forever, daemon=True)
    thread.start()
    return httpd


def requests_to(path_end):
    with _lock:
        return [r for r in REQUESTS if r["path"].endswith(path_end)]
