import sys,os,html
OUT=sys.argv[1]; os.makedirs(OUT,exist_ok=True)
P='#7047eb';INK='#25252d';MUT='#6b6b76';LINE='#e2e2ea';SOFT='#ede9fe';OK='#166534';OKB='#dcfce7'
CSS='''text{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif}
.f,.p,.w,.r,.o,.gx{transform-box:fill-box;transform-origin:center;animation-duration:.4s;animation-timing-function:cubic-bezier(.2,.8,.3,1);animation-fill-mode:both;animation-delay:var(--d)}
.f{animation-name:f}.p{animation-name:p}.r{animation-name:r;transform-origin:left}.w{animation-name:w;animation-timing-function:linear}.o{animation-name:o;animation-duration:.25s}.gx{animation-name:gx;transform-origin:left}
@keyframes f{from{opacity:0;transform:translateY(10px)}}
@keyframes p{from{opacity:0;transform:scale(.4)}}
@keyframes r{from{opacity:0;transform:translateX(-24px)}}
@keyframes gx{from{transform:scaleX(0)}}
@keyframes w{from{clip-path:inset(0 100% 0 0)}to{clip-path:inset(0 0 0 0)}}
@keyframes o{from{opacity:1}to{opacity:0}}
.c{opacity:0;animation:c var(--t) linear both var(--d)}
@media (prefers-reduced-motion:reduce){*{animation:none!important}.o,.c{opacity:0!important}}'''
def T(x,y,s,size=16,fill=INK,w=400,a='start'):
    return f'<text x="{x}" y="{y}" font-size="{size}" fill="{fill}" font-weight="{w}" text-anchor="{a}">{html.escape(s,quote=False)}</text>'
def R(x,y,w,h,rx=6,fill='#fff',st=None,ex=''):
    return f'<rect x="{x}" y="{y}" width="{w}" height="{h}" rx="{rx}" fill="{fill}"'+(f' stroke="{st}"' if st else '')+f' {ex}/>'
def A(k,d,*c,dur=None):
    return f'<g class="{k}" style="--d:{d}s'+(f';animation-duration:{dur}s' if dur else '')+'">'+''.join(c)+'</g>'
def btn(x,y,w,s,fill=P,ink='#fff',st=None,h=34):
    return R(x,y,w,h,5,fill,st)+T(x+w/2,y+h/2+5.5,s,15,ink,600,'middle')
CUR='<path d="M0 0v20l5-4.6 3.4 7.4 3.4-1.6-3.3-7.2H15z" fill="#25252d" stroke="#fff" stroke-width="1.6" stroke-linejoin="round"/>'
def cursor(points,d,t):
    # points: (percent, x, y, scale)
    k=''.join(f'{p}%{{opacity:{0 if p in(0,100) else 1};transform:translate({x}px,{y}px) scale({s})}}' for p,x,y,s in points)
    return f'<g class="c" style="--d:{d}s;--t:{t}s">{CUR}</g>',f'@keyframes c{{{k}}}'
def mug(x,y,s=1,bg=SOFT,ink=P):
    return f'<g transform="translate({x} {y}) scale({s})">'+R(0,0,44,44,6,bg)+f'<path d="M12 13h16v12a6 6 0 0 1-6 6h-4a6 6 0 0 1-6-6zM28 16h2.5a4.5 4.5 0 0 1 0 9H28" fill="none" stroke="{ink}" stroke-width="2.2"/></g>'
def bowl(x,y,s=1,bg='#dbeafe',ink='#1d4ed8'):
    return f'<g transform="translate({x} {y}) scale({s})">'+R(0,0,44,44,6,bg)+f'<path d="M9 19h26a13 13 0 0 1-9 12h-8a13 13 0 0 1-9-12z" fill="none" stroke="{ink}" stroke-width="2.2" stroke-linejoin="round"/></g>'
def vase(x,y,s=1,bg='#fef3c7',ink='#b45309'):
    return f'<g transform="translate({x} {y}) scale({s})">'+R(0,0,44,44,6,bg)+f'<path d="M17 9h10M18 9c0 7-6 8-6 15 0 6 4 10 10 10s10-4 10-10c0-7-6-8-6-15" fill="none" stroke="{ink}" stroke-width="2.2" stroke-linecap="round"/></g>'
def pin(x,y,fill=P,s=1):
    return f'<g transform="translate({x} {y}) scale({s})"><path d="M0 0c-9-11-14-17-14-24a14 14 0 0 1 28 0c0 7-5 13-14 24z" fill="{fill}" stroke="#fff" stroke-width="2"/><circle cy="-24" r="5" fill="#fff"/></g>'
def tick(x,y,r=11):
    return f'<circle cx="{x}" cy="{y}" r="{r}" fill="#16a34a"/><path d="M{x-5} {y}l3.5 3.6 6.5-7" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/>'
def save(n,title,body,extra=''):
    s=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 640 360" role="img"><title>{html.escape(title)}</title><style>{CSS}{extra}</style><rect width="640" height="360" fill="#f6f4fe"/>{body}</svg>'
    open(f'{OUT}/{n}.svg','w').write(s); print(n,len(s))

# 1 Live search: results with picture, price and category appear while typing.
row=lambda i,ic,n,c,p:A('f',1.7+i*.35,ic(118,134+i*62),T(178,152+i*62,n,17,INK,600),T(178,172+i*62,c,14,MUT),T(522,162+i*62,p,17,INK,600,'end'))
save('live-search','Matching products appear while a customer types',
 R(100,40,440,52,8,'#fff',P)+T(124,72,'Search products live',17,'#8a8a96').replace('<text','<text class="o" style="--d:.5s"',1)+A('w',.6,T(124,72,'ceramic',18,INK,500),dur=.9)
 +f'<path d="M420 50v32" stroke="{LINE}"/>'+T(440,72,'All',16,MUT)+'<path d="M476 63l6 6 6-6" fill="none" stroke="#6b6b76" stroke-width="2"/>'
 +'<circle cx="514" cy="64" r="8" fill="none" stroke="#7047eb" stroke-width="2.4"/><path d="M520 70l6 6" stroke="#7047eb" stroke-width="2.4" stroke-linecap="round"/>'
 +A('f',1.45,R(100,104,440,214,8,'#fff',LINE),f'<path d="M116 188h408M116 250h408" stroke="{LINE}"/>')
 +row(0,mug,'Ceramic mug','Kitchen','$18.00')+row(1,bowl,'Ceramic bowl','Kitchen','$24.00')+row(2,vase,'Ceramic vase','Home decor','$42.00'))

# 2 Live chat: Chat Now on the store page opens a chat with the vendor.
cu,ck=cursor([(0,330,300,1),(15,330,300,1),(60,196,176,1),(72,196,176,.8),(84,196,176,1),(100,196,176,1)],.2,1.5)
save('live-chat','A customer chats with a vendor from the store page',
 R(40,36,560,288,8,'#fff',LINE)+f'<path d="M40 44a8 8 0 0 1 8-8h544a8 8 0 0 1 8 8v56H40z" fill="{SOFT}"/>'
 +f'<circle cx="92" cy="106" r="28" fill="#fff" stroke="{LINE}"/>'+mug(74,88,.82,'#fff')
 +T(132,130,'Clay Studio',19,INK,700)+btn(132,150,108,'Chat Now')
 +''.join(R(64+i*78,212,66,86,6,'#f7f7fa') for i in range(3))+mug(75,226)+bowl(153,226)+vase(231,226)
 +A('p',1.7,R(326,60,250,248,10,'#fff',LINE),f'<path d="M326 70a10 10 0 0 1 10-10h230a10 10 0 0 1 10 10v32H326z" fill="{P}"/>',T(344,87,'Clay Studio',16,'#fff',600))
 +A('f',2.3,R(382,118,178,54,10,P),T(396,140,'Is this mug safe',15,'#fff'),T(396,160,'for a dishwasher?',15,'#fff'))
 +'<g class="o" style="--d:3.9s"><g class="f" style="--d:3s">'+R(342,188,62,32,10,'#f0f0f4')+''.join(f'<circle cx="{358+i*15}" cy="204" r="4" fill="#8a8a96"/>' for i in range(3))+'</g></g>'
 +A('f',4,R(342,188,170,54,10,'#f0f0f4'),T(356,210,'Yes, it is. I can',15),T(356,230,'ship it today.',15))+cu,ck)

# 3 Elementor: widgets become a store page.
wid=['Store Banner','Profile Picture','Store Name','Follow Button','Latest Products']
cu,ck=cursor([(0,110,84,1),(12,110,84,.85),(45,400,96,.85),(55,400,96,1),(88,400,200,1),(100,400,200,1)],.2,1.6)
save('elementor','Store widgets build a custom store page in Elementor',
 R(28,28,584,304,8,'#fff',LINE)+f'<path d="M206 28v304" stroke="{LINE}"/>'+T(46,56,'Elements',16,INK,700)
 +''.join(R(44,70+i*50,146,40,5,'#f7f7fa',LINE)+f'<path d="M57 {85+i*50}h8M57 {90+i*50}h8M57 {95+i*50}h8" stroke="#8a8a96" stroke-width="1.8"/>'+T(74,95+i*50,w,14.5,INK,500) for i,w in enumerate(wid))
 +R(224,46,370,268,6,'none','#cfcfe0','stroke-dasharray="5 5"')
 +A('f',1,R(232,54,354,92,5,P),'<circle cx="540" cy="70" r="46" fill="#fff" opacity=".12"/><circle cx="500" cy="146" r="0" fill="#fff"/>')
 +A('p',1.9,f'<circle cx="276" cy="146" r="30" fill="#fff" stroke="{LINE}" stroke-width="2"/>',mug(257,127,.86,'#fff'))
 +A('f',2.5,T(318,176,'Clay Studio',20,INK,700))+A('p',3.1,btn(494,158,84,'Follow','#fff',P,P,30))
 +''.join(A('f',3.7+i*.2,R(236+i*118,206,108,98,6,'#fff',LINE),ic(268+i*118,214),T(290+i*118,288,pr,15,INK,600,'middle')) for i,(ic,pr) in enumerate(((mug,'$18.00'),(bowl,'$24.00'),(vase,'$42.00'))))+cu,ck)

# 4 Delivery time: delivery or pickup, date, then a time slot, at checkout.
days=''
for i in range(28):
    x=72+(i%7)*36;y=196+(i//7)*32; days+=T(x,y,str(i+1),14.5,'#b4b4c0' if i<9 else INK,400,'middle')
cu,ck=cursor([(0,330,300,1),(30,256,226,1),(38,256,226,.8),(46,256,226,1),(82,480,212,1),(90,480,212,.8),(96,480,212,1),(100,480,212,1)],.5,2.8)
save('delivery-time','A customer picks a delivery date and time slot at checkout',
 R(32,24,576,312,8,'#fff',LINE)+T(52,54,'Delivery details',18,INK,700)+T(52,76,'Clay Studio',15,MUT)
 +R(52,92,120,36,5,SOFT,P)+T(112,116,'Delivery',15,P,600,'middle')+R(180,92,130,36,5,'#fff',LINE)+T(245,116,'Store Pickup',15,INK,500,'middle')
 +R(52,140,256,178,6,'#fff',LINE)+T(180,164,'January',15,INK,600,'middle')
 +A('p',1.7,f'<circle cx="252" cy="223" r="15" fill="{P}"/>')+days+A('p',1.7,T(252,228,'13',14.5,'#fff',700,'middle')).replace('class="p"','class="f"')
 +T(334,164,'Select time slot',15,INK,600)
 +A('f',2,R(334,176,120,40,5,'#fff',LINE),T(394,201,'9 – 10 am',15,INK,500,'middle'),R(334,224,120,40,5,'#f4f4f6'),T(394,249,'11 – 12 pm',15,'#a0a0ac',500,'middle'),R(466,224,120,40,5,'#fff',LINE),T(526,249,'2 – 3 pm',15,INK,500,'middle'),R(466,176,120,40,5,'#fff',LINE),T(526,201,'10 – 11 am',15,INK,500,'middle'))
 +A('p',3.1,R(466,176,120,40,5,P),T(526,201,'10 – 11 am',15,'#fff',600,'middle'))
 +A('f',3.8,R(334,278,252,40,6,OKB),tick(356,298,10),T(376,303,'13 January, 10 – 11 am',15,OK,600))+cu,ck)

# 5 Geolocation: search near a place, change the radius, open a store on the map.
save('geolocation','Customers find stores near them on a map',
 R(28,24,584,312,8,'#e8f3ea')
 +'<path d="M28 250c90-40 150 20 240-10s190-120 344-70v166H28z" fill="#cfe6f7"/>'
 +'<path d="M28 150l220-30 120 70 244-60M200 84l40 252M430 84l-30 252" fill="none" stroke="#fff" stroke-width="9"/><path d="M28 210l170 20 190-40 224 40" fill="none" stroke="#fff" stroke-width="5"/>'
 +'<path d="M28 32a8 8 0 0 1 8-8h568a8 8 0 0 1 8 8v52H28z" fill="#fff"/>'
 +R(44,36,190,36,5,'#fff',LINE)+A('w',.4,T(58,60,'Dhaka',16,INK,500),dur=.5)+T(256,60,'Radius',15,MUT)
 +f'<path d="M316 54h170" stroke="{LINE}" stroke-width="5" stroke-linecap="round"/>'+A('gx',1.1,f'<path d="M316 54h110" stroke="{P}" stroke-width="5" stroke-linecap="round"/>',dur=.8)
 +f'<circle cx="426" cy="54" r="9" fill="{P}" class="k"/>'+A('f',1.7,T(502,60,'10 km',15,INK,600))
 +A('p',1.1,f'<circle cx="318" cy="212" r="104" fill="{P}" fill-opacity=".13" stroke="{P}" stroke-width="2"/>',dur=.8)
 +'<circle cx="318" cy="212" r="7" fill="#1d4ed8" stroke="#fff" stroke-width="3"/>'
 +A('f',2,pin(256,232))+A('f',2.2,pin(384,262))+A('f',2.4,pin(330,166))+pin(560,250,'#a9a9b8',.85)+pin(100,300,'#a9a9b8',.85)
 +A('p',3.2,R(368,104,214,72,8,'#fff',LINE),T(384,134,'Clay Studio',17,INK,700),T(384,156,'Gulshan, Dhaka',14.5,MUT),mug(526,118))
 ,'.k{animation:k .8s cubic-bezier(.2,.8,.3,1) 1.1s both}@keyframes k{from{transform:translateX(-110px)}}')

# 6 Import/export: one CSV file becomes many products.
save('import-export','A vendor imports many products from one CSV file',
 R(28,28,584,304,8,'#fff',LINE)+T(48,60,'Import products from a CSV file',18,INK,700)
 +A('f',.3,R(48,82,152,166,8,'#f7f7fa',LINE),'<path d="M96 108h38l22 22v56a5 5 0 0 1-5 5H96a5 5 0 0 1-5-5v-73a5 5 0 0 1 5-5z" fill="#fff" stroke="#16a34a" stroke-width="2.4"/><path d="M134 108v22h22" fill="none" stroke="#16a34a" stroke-width="2.4"/>',T(124,166,'CSV',17,'#166534',700,'middle'),T(124,226,'products.csv',15,INK,500,'middle'))
 +btn(48,264,152,'Continue',h=40)
 +A('r',1,'<path d="M212 166h26m-9-9 9 9-9 9" fill="none" stroke="#7047eb" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"/>')
 +R(254,82,338,222,8,'#fff',LINE)+f'<path d="M254 130h338M254 178h338M254 226h338" stroke="{LINE}"/>'
 +''.join(A('r',1.5+i*.4,ic(268,88+i*48,.82),T(318,112+i*48,n,16,INK,600),T(576,112+i*48,p,16,INK,500,'end')) for i,(ic,n,p) in enumerate(((mug,'Ceramic mug','$18.00'),(bowl,'Ceramic bowl','$24.00'),(vase,'Ceramic vase','$42.00'))))
 +R(270,242,306,8,4,'#ececf2')+A('gx',1.3,R(270,242,306,8,4,P),dur=1.9)
 +A('f',3.4,tick(282,277),T(302,283,'Import complete!',17,OK,700)))

# 7 Vendor subscription: vendors buy a plan, then it renews.
def pack(x,n,p,items,d,hot):
    return A('f',d,R(x,70,170,204,8,'#fff',P if hot else LINE,'stroke-width="2"' if hot else ''),T(x+85,102,n,17,INK,600,'middle'),T(x+85,140,p,28,P,700,'middle'),T(x+85,162,'every month',14,MUT,400,'middle'),T(x+85,194,items,15,INK,400,'middle'),btn(x+22,218,126,'Buy Now',P if hot else '#fff','#fff' if hot else P,P,38))
cu,ck=cursor([(0,520,320,1),(55,330,240,1),(68,330,240,.8),(80,330,240,1),(100,330,240,1)],1.1,1.5)
save('vendor-subscription','Vendors pay a recurring fee to sell on the marketplace',
 T(320,46,'Vendors choose a plan',19,INK,700,'middle')
 +pack(43,'Basic','$10','20 products',.2,False)+pack(235,'Growth','$25','100 products',.4,True)+pack(427,'Studio','$60','500 products',.6,False)
 +A('p',2.4,R(257,218,126,38,5,OKB),T(320,243,'Your Pack',15,OK,700,'middle'))
 +A('f',3,R(112,290,416,48,8,'#fff',LINE),T(132,320,'You earn',16,MUT))
 +''.join(A('p',3.3+i*.35,R(214+i*102,300,94,28,14,OKB),T(261+i*102,320,f'{m} +$25',14,OK,600,'middle')) for i,m in enumerate(('Jan','Feb','Mar')))+cu,ck)

# 8 Shipment: tracking details and status updates that the customer sees.
st=['Processing','Ready for pickup','On the way','Delivered'];X=[92,244,396,548]
save('shipment-tracking','A customer follows an order until it is delivered',
 R(28,28,584,304,8,'#fff',LINE)+T(50,62,'Shipment',19,INK,700)+T(590,62,'Order #1042',15,MUT,400,'end')
 +A('f',.3,R(50,80,540,62,6,'#f7f7fa'),T(68,106,'Shipping Provider',13.5,MUT),T(68,128,'FedEx',16,INK,600),T(280,106,'Tracking Number',13.5,MUT),T(280,128,'7940 2281 5530',16,INK,600))
 +f'<path d="M92 206h456" stroke="{LINE}" stroke-width="5" stroke-linecap="round"/>'+A('gx',.9,f'<path d="M92 206h456" stroke="{P}" stroke-width="5" stroke-linecap="round"/>',dur=2.7).replace('--d:0.9s','--d:0.9s;animation-timing-function:linear')
 +''.join(f'<circle cx="{x}" cy="206" r="11" fill="#fff" stroke="{LINE}" stroke-width="3"/>'+A('p',.8+i*.9,tick(x,206,13))+A('f',.8+i*.9,T(x,246,s,15,INK,600,'middle')) for i,(x,s) in enumerate(zip(X,st)))
 +f'<g class="tr"><path d="M-26-26h28v20h-28zM2-19h12l8 8v5H2z" fill="{P}"/><circle cx="-14" cy="-5" r="5" fill="{INK}" stroke="#fff" stroke-width="2"/><circle cx="12" cy="-5" r="5" fill="{INK}" stroke="#fff" stroke-width="2"/></g>'
 +A('f',4,R(196,270,248,44,6,OKB),tick(220,292),T(240,298,'Received by the customer',15.5,OK,600))
 ,'.tr{transform:translate(548px,190px);animation:tr 2.7s linear .9s both}@keyframes tr{from{transform:translate(92px,190px)}}')

# 9 PayPal Marketplace: one payment, two shares.
save('paypal-marketplace','A PayPal payment is split between the vendor and the marketplace',
 A('f',.2,R(40,112,180,136,8,'#fff',LINE),mug(108,126),T(130,196,'Order #1042',15,MUT,400,'middle'),T(130,228,'$100.00',24,INK,700,'middle'))
 +A('gx',.9,'<path d="M228 180h44" stroke="#7047eb" stroke-width="3" stroke-linecap="round"/>')
 +A('p',1.3,R(280,146,100,68,8,'#003087'),T(330,187,'PayPal',21,'#fff',700,'middle'))
 +A('gx',2,'<path d="M388 172C420 172 416 112 444 112M388 188c32 0 28 60 56 60" fill="none" stroke="#7047eb" stroke-width="3" stroke-linecap="round"/>')
 +A('f',2.5,R(452,66,152,92,8,'#fff',LINE),T(528,94,'Vendor',15,MUT,400,'middle'),T(528,128,'$90.00',24,INK,700,'middle'))
 +A('f',2.8,R(452,202,152,92,8,'#fff',LINE),T(528,230,'You',15,MUT,400,'middle'),T(528,264,'$10.00',24,INK,700,'middle'))
 +A('p',3.4,tick(604,66,12))+A('p',3.7,tick(604,202,12)))

# 10 Social onboarding: one click on the registration form instead of typing.
soc=[('f','#1877f2'),('X','#111'),('G','#fff'),('in','#0a66c2')]
cu,ck=cursor([(0,470,320,1),(45,341,258,1),(58,341,258,.8),(70,341,258,1),(100,341,258,1)],.5,1.6)
save('social-onboarding','A person signs up with an account they already have',
 '<g class="o" style="--d:2.4s">'+R(170,28,300,304,8,'#fff',LINE)+T(320,64,'Register',20,INK,700,'middle')
 +T(194,96,'Email address',14,MUT)+R(194,104,252,36,5,'#fff',LINE)+btn(194,156,252,'Register',h=38)
 +T(320,222,'Or continue with',14,MUT,400,'middle')
 +''.join(A('p',.2+i*.12,R(212+i*58,240,44,44,22,c,LINE),T(234+i*58,268,n,18,'#fff' if c!='#fff' else '#c5221f',700,'middle')) for i,(n,c) in enumerate(soc))
 +'</g>'
 +A('p',2.6,R(170,84,300,192,8,'#fff',LINE),'<circle cx="320" cy="136" r="26" fill="#ede9fe"/><circle cx="320" cy="129" r="8" fill="#7047eb"/><path d="M304 152a16 13 0 0 1 32 0z" fill="#7047eb"/>',T(320,194,'Elena Marchetti',19,INK,700,'middle'))
 +A('f',3.1,R(230,214,180,38,6,OKB),tick(254,233,10),T(274,238,'Account ready',15.5,OK,600))+cu,ck)

# 11 Email verification: register, open the email, confirm, log in.
cu,ck=cursor([(0,470,320,1),(45,322,236,1),(58,322,236,.8),(70,322,236,1),(100,322,236,1)],1.7,1.5)
save('email-verification','A new person confirms their email before they log in',
 '<g class="o" style="--d:1.2s">'+R(170,60,300,240,8,'#fff',LINE)+T(320,100,'Register',20,INK,700,'middle')+T(194,134,'Email address',14,MUT)+R(194,142,252,38,5,'#fff',LINE)+A('w',.2,T(206,167,'elena@example.com',15),dur=.6)+btn(194,206,252,'Register',h=40)+'</g>'
 +'<g class="o" style="--d:3.3s">'+A('f',1.4,R(140,50,360,250,8,'#fff',LINE),'<rect x="292" y="74" width="56" height="40" rx="5" fill="#ede9fe" stroke="#7047eb" stroke-width="2.4"/><path d="M294 78l26 20 26-20" fill="none" stroke="#7047eb" stroke-width="2.4"/>',T(320,150,'Confirm your email',19,INK,700,'middle'),T(320,178,'One click and your account is ready.',14.5,MUT,400,'middle'),btn(230,208,180,'Click Here',h=42))+'</g>'
 +A('p',3.4,R(170,100,300,160,8,'#fff',LINE),tick(320,150,22).replace('M315 150l3.5 3.6 6.5-7','M310 150l7 7.2 13-14').replace('stroke-width="2.4"','stroke-width="3.6"'),T(320,206,'Email verified',19,INK,700,'middle'),T(320,232,'You can now log in',15,MUT,400,'middle'))+cu,ck)

# 12 Color customizer: another palette recolors the vendor dashboard.
def dash(nav,main,soft):
    return R(196,40,404,280,8,'#fff',LINE)+f'<path d="M196 48a8 8 0 0 1 8-8h104v280H204a8 8 0 0 1-8-8z" fill="{nav}"/>'+R(208,92,88,30,5,main)+''.join(T(220,y,s,13.5,c,600) for y,s,c in((76,'Dashboard',soft),(112,'Products','#fff'),(148,'Orders',soft),(182,'Withdraw',soft)))+T(328,76,'Products',18,INK,700)+btn(478,54,104,'Add new',main)+''.join(R(328,106+i*66,254,54,6,'#f7f7fa')+ic(334,111+i*66)+T(390,138+i*66,n,14.5,INK,600) for i,(ic,n) in enumerate(((mug,'Ceramic mug'),(bowl,'Ceramic bowl'),(vase,'Ceramic vase'))))
pal=[('#322067','#7047EB','#DACEFF'),('#1B233B','#F05025','#ffcbbc'),('#38748C','#34ABDB','#C6EFFF')]
cu,ck=cursor([(0,150,330,1),(45,110,246,1),(58,110,246,.8),(70,110,246,1),(100,110,246,1)],.4,1.6)
save('color-customizer','The vendor dashboard takes the colors of the chosen palette',
 T(40,66,'Color palette',15,INK,700)+''.join(R(40,84+i*66,132,50,8,'#fff',LINE)+''.join(R(48+k*39,92+i*66,38,34,4,c) for k,c in enumerate(q)) for i,q in enumerate(pal))
 +'<g class="o" style="--d:1.4s">'+R(38,82,136,54,9,'none',P,'stroke-width="3"')+'</g>'+A('f',1.4,R(38,214,136,54,9,'none','#1f7fa6','stroke-width="3"'))
 +dash('#322067','#7047EB','#DACEFF')+A('w',1.6,dash('#38748C','#1f7fa6','#e6f7ff'),dur=1.2)+cu,ck)

