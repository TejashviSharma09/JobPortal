import sqlite3,time,statistics,random
r=random.Random(42); c=sqlite3.connect(':memory:')
c.executescript("""create table job_listings(id integer primary key, employer_id integer, company_id integer, category text, experience text, salary integer, title text, deleted_at text, created_at integer); create table job_applications(id integer primary key, job_id integer,user_id integer,expected_salary integer,created_at integer); create index fk_employer on job_listings(employer_id); create index fk_company on job_listings(company_id); create index fk_app_job on job_applications(job_id); create index fk_app_user on job_applications(user_id);""")
c.executemany('insert into job_listings values(?,?,?,?,?,?,?,?,?)',((i,r.randrange(1,101),r.randrange(1,101),r.choice(['IT','Finance','Sales','Marketing']),r.choice(['entry','intermediate','senior']),r.randrange(5000,150000),'developer 'str(i), None if r.random()<.88 else 'archived', i//3) for i in range(1,30001)))
# One high-volume posting plus ordinary applications, with bounded distinct user ids per job.
c.executemany('insert into job_applications values(?,?,?,?,?)',((i,1 if i<=30000 else r.randrange(2,30001),i if i<=30000 else r.randrange(1,30001),r.randrange(5000,150000),i//3) for i in range(1,150001)))
qs=[
('public listing','select id,title,salary,employer_id,created_at from job_listings where deleted_at is null order by created_at desc,id desc limit 15',()),
('category listing','select id,title,salary,employer_id,created_at from job_listings where deleted_at is null and category=? order by created_at desc,id desc limit 15',('IT',)),
('employer dashboard','select id,title,salary,created_at from job_listings where employer_id=? order by created_at desc,id desc limit 5',(25,)),
('candidate history','select id,job_id,expected_salary,created_at from job_applications where user_id=? order by created_at desc,id desc limit 15',(500,)),
('duplicate lookup','select 1 from job_applications where job_id=? and user_id=? limit 1',(1,29999)),
('deep offset applicants','select id,user_id,created_at from job_applications where job_id=? order by id desc limit 10 offset 20000',(1,)),
('deep cursor applicants','select id,user_id,created_at from job_applications where job_id=? and id<? order by id desc limit 10',(1,10001)),
]
def sample(label):
 c.execute('analyze')
 print(label)
 for name,sql,p in qs:
  plan='; '.join(x[3] for x in c.execute('explain query plan 'sql,p))
  c.execute(sql,p).fetchall()
  ts=[]
  for _ in range(15):
   t=time.perf_counter_ns(); c.execute(sql,p).fetchall(); ts.append((time.perf_counter_ns()-t)/1e6)
  print(name,round(statistics.median(ts),3),plan)
sample('before')
c.executescript("""create index jp_jobs_public_idx on job_listings(deleted_at,created_at,id);create index jp_jobs_category_idx on job_listings(deleted_at,category,created_at,id);create index jp_jobs_employer_idx on job_listings(employer_id,created_at,id);create index jp_jobs_company_idx on job_listings(company_id,created_at,id);create index jp_apps_user_idx on job_applications(user_id,created_at,id);create index jp_apps_job_user_idx on job_applications(job_id,user_id);create index jp_apps_job_cursor_idx on job_applications(job_id,id);""")
sample('after')