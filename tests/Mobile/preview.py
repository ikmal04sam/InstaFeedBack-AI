"""Preview synthetic Inertia pages locally after running MobileLayoutsTest with MOBILE_PREVIEW=1."""
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path
from urllib.parse import urlsplit
import mimetypes, re
root = Path(__file__).resolve().parents[2]
fixtures = root / 'storage/framework/testing/mobile'
class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        url = urlsplit(self.path)
        path = url.path
        if path == '/':
            content = Path(__file__).with_name('preview.html').read_bytes()
        elif path in ['/dashboard','/uat']:
            key = 'uat' if path == '/uat' else 'report' if 'essay=' in url.query else 'editor' if 'section=' in url.query else 'dashboard'
            content = (fixtures / (key+'.html')).read_bytes()
        elif re.fullmatch(r'/build/assets/[a-zA-Z0-9_.-]+|/logo.svg|/favicon.ico', path) and (root/'public'/path[1:]).is_file():
            content = (root/'public'/path[1:]).read_bytes()
        else:
            return self.send_error(404)
        self.send_response(200)
        self.send_header('Content-Type', 'text/javascript' if path.endswith('.js') else mimetypes.guess_type(path)[0] or 'text/html; charset=utf-8')
        self.send_header('Cache-Control','no-store')
        self.end_headers()
        self.wfile.write(content)
    def log_message(self,*args):
        pass

if __name__ == '__main__':
    ThreadingHTTPServer(('127.0.0.1',8964), Handler).serve_forever()
