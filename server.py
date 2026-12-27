# يعيد ردود المتجر المحفوظة، نسخة لكل منفذ، ويسجّل قياسات الصفحة
import json,sys,threading,os,time,re
from http.server import ThreadingHTTPServer,BaseHTTPRequestHandler
R=os.path.dirname(os.path.abspath(__file__)); M=json.load(open(R+'/site/map.json')); V=sys.argv[1].split(','); STYLE=(sys.argv[2] if len(sys.argv)>2 else 'sheet').encode()
P=open(R+'/probe.js').read(); LOG=open('/tmp/probe.jsonl','a'); L=threading.Lock()
def mk(v):
    class H(BaseHTTPRequestHandler):
        protocol_version='HTTP/1.1'
        def log_message(s,*a): pass
        def out(s,b,t,c=200): s.send_response(c); s.send_header('Content-Type',t); s.send_header('Content-Length',str(len(b))); s.send_header('Cache-Control','no-store'); s.end_headers(); s.wfile.write(b)
        def do_POST(s):
            b=s.rfile.read(int(s.headers.get('Content-Length') or 0))
            if s.path=='/__log':
                with L: LOG.write(json.dumps({'v':v,'d':json.loads(b)})+'\n'); LOG.flush()
                return s.out(b'ok','text/plain')
            time.sleep(.4); s.out(json.dumps({'error':{'message':'البيانات غير صحيحة'}}).encode(),'application/json',422)
        def do_GET(s):
            q=s.path.split('?')[0]
            for f in('js/main.js','css/style.css','css/dark.css'):
                if q=='/'+f: return s.out(open(f'{R}/v/{v}/{f}','rb').read(),'text/javascript' if f.endswith('js') else 'text/css')
            e=M.get(s.path) or next((x for k,x in M.items() if k.split('?')[0]==q),None)
            if not e: return s.out(b'','text/plain',404)
            b=open(R+'/site/'+e['f'],'rb').read()
            if q=='/': b=re.sub(rb'class="auth-overlay[^"]*"',b'class="auth-overlay au-'+STYLE+b'"',b).replace(b'</body>',('<script>'+P+'</script></body>').encode())
            if q=='/api/settings/public': b=b.replace(b'"reset_whatsapp":true',b'"reset_whatsapp":false')
            s.out(b,e['t'],e['s'])
    return H
for i,v in enumerate(V): threading.Thread(target=ThreadingHTTPServer(('127.0.0.1',8001+i),mk(v)).serve_forever,daemon=False).start()
print('ready',V,flush=True)
